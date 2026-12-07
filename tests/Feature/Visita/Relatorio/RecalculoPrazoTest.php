<?php

namespace Tests\Feature\Visita\Relatorio;

use App\Enums\TipoAjusteContabilizacao;
use App\Enums\TipoRelatorio;
use App\Enums\VisitaOrigem;
use App\Enums\VisitaStatus;
use App\Enums\VisitaTipo;
use App\Models\Cidade;
use App\Models\Estado;
use App\Models\Hospital;
use App\Models\User;
use App\Models\Visita;
use App\Models\VisitaAjusteContabilizacao;
use App\Models\VisitaRelatorio;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecalculoPrazoTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_lista_sem_alterar(): void
    {
        $relatorio = $this->criarRelatorio('2026-06-15 09:00:00', '2026-06-17 20:00:00');

        $this->artisan('relatorios:recalcular-prazo', ['--dry-run' => true])
            ->expectsOutputToContain('1 relatório(s) seriam corrigidos')
            ->assertSuccessful();

        $this->assertTrue($relatorio->fresh()->fora_do_prazo);
    }

    public function test_corrige_somente_relatorios_no_prazo_pela_regra_nova_sem_ajuste(): void
    {
        $noPrazo        = $this->criarRelatorio('2026-06-15 09:00:00', '2026-06-17 23:59:59');
        $atrasado       = $this->criarRelatorio('2026-06-15 09:00:00', '2026-06-18 00:00:00');
        $comAjuste      = $this->criarRelatorio('2026-06-15 09:00:00', '2026-06-17 20:00:00');
        $updatedAtAntes = $noPrazo->updated_at->toDateTimeString();

        VisitaAjusteContabilizacao::query()->create([
            'visita_id'         => $comAjuste->visita_id,
            'voluntario_id'     => $comAjuste->autor_id,
            'relatorio_id'      => $comAjuste->id,
            'administrador_id'  => $comAjuste->autor_id,
            'tipo'              => TipoAjusteContabilizacao::AceiteRelatorioForaPrazo,
            'tipo_participacao' => 'palhaco',
            'justificativa'     => 'Aceite manual registrado antes da mudança de regra.',
            'dados_anteriores'  => ['fora_do_prazo' => true, 'aceito_para_contabilizacao' => false],
            'dados_posteriores' => ['fora_do_prazo' => true, 'aceito_para_contabilizacao' => true],
        ]);

        $this->artisan('relatorios:recalcular-prazo')
            ->expectsOutputToContain('1 relatório(s) corrigido(s)')
            ->assertSuccessful();

        $this->assertFalse($noPrazo->fresh()->fora_do_prazo);
        $this->assertSame($updatedAtAntes, $noPrazo->fresh()->updated_at->toDateTimeString());
        $this->assertTrue($atrasado->fresh()->fora_do_prazo);
        $this->assertTrue($comAjuste->fresh()->fora_do_prazo);
        $this->assertDatabaseCount('visitas_ajustes_contabilizacao', 1);
    }

    private function criarRelatorio(string $fimEm, string $enviadoEm): VisitaRelatorio
    {
        Carbon::setTestNow(Carbon::parse($fimEm)->subDay());
        $autor  = User::factory()->create();
        $visita = Visita::query()->create([
            'hospital_id'   => $this->criarHospital()->id,
            'criado_por_id' => $autor->id,
            'inicio_em'     => Carbon::parse($fimEm)->subHours(2),
            'fim_em'        => $fimEm,
            'tipo'          => VisitaTipo::Hospital,
            'status'        => VisitaStatus::Realizada,
            'origem'        => VisitaOrigem::Sistema,
        ]);

        Carbon::setTestNow($enviadoEm);
        $relatorio = VisitaRelatorio::query()->create([
            'visita_id'      => $visita->id,
            'autor_id'       => $autor->id,
            'tipo_relatorio' => TipoRelatorio::Geral,
            'resumo'         => 'Relatório marcado pela regra de 48h',
            'enviado_em'     => $enviadoEm,
            'fora_do_prazo'  => true,
        ]);
        Carbon::setTestNow();

        return $relatorio;
    }

    private function criarHospital(): Hospital
    {
        $estado = Estado::query()->firstOrCreate(['sigla' => 'RS'], ['nome' => 'RS']);
        $cidade = Cidade::query()->where('nome', 'POA')->where('estado_id', $estado->id)->first()
            ?? Cidade::query()->forceCreate(['nome' => 'POA', 'estado_id' => $estado->id]);

        return Hospital::query()->create([
            'cidade_id' => $cidade->id,
            'nome'      => 'Hospital Teste ' . uniqid(),
            'cnpj'      => (string) random_int(10000000000000, 99999999999999),
            'endereco'  => 'Rua 1',
            'telefone'  => '51999999999',
            'email'     => 'a@b.com',
            'ativo'     => true,
        ]);
    }
}
