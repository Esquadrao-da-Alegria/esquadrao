<?php

namespace Tests\Feature\Visita;

use App\Enums\PapelNaVisita;
use App\Enums\StatusParticipacao;
use App\Enums\TipoAjusteContabilizacao;
use App\Enums\TipoParticipacao;
use App\Enums\TipoRelatorio;
use App\Enums\VisitaOrigem;
use App\Enums\VisitaStatus;
use App\Enums\VisitaTipo;
use App\Models\Ala;
use App\Models\Cargo;
use App\Models\Cidade;
use App\Models\Estado;
use App\Models\Hospital;
use App\Models\MetaMensalHospital;
use App\Models\User;
use App\Models\Visita;
use App\Models\VisitaAjusteContabilizacao;
use App\Models\VisitaCorrecaoLocalizacao;
use App\Models\VisitaParticipante;
use App\Models\VisitaRelatorio;
use App\Models\Voluntario;
use App\Queries\Dashboard\Visita\Hospital\Queries as DashboardHospitalQueries;
use App\Services\Visita\Meta\Service as MetaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CorrecaoLocalizacaoTest extends TestCase
{
    use RefreshDatabase;

    private const MOTIVO = 'Visita cadastrada no hospital errado.';

    private Cidade $cidadeOrigem;

    private Cidade $cidadeDestino;

    private Hospital $hospitalOrigem;

    private Hospital $hospitalDestino;

    private Ala $alaOrigem;

    private Ala $alaDestino;

    private User $admin;

    private User $lider;

    private Visita $visita;

    protected function setUp(): void
    {
        parent::setUp();

        $estado = Estado::query()->create(['nome' => 'Rio Grande do Sul', 'sigla' => 'RS']);
        $this->cidadeOrigem = Cidade::query()->forceCreate(['nome' => 'Porto Alegre', 'estado_id' => $estado->id]);
        $this->cidadeDestino = Cidade::query()->forceCreate(['nome' => 'Pelotas', 'estado_id' => $estado->id]);
        $this->hospitalOrigem = $this->criarHospital($this->cidadeOrigem, 'Hospital X');
        $this->hospitalDestino = $this->criarHospital($this->cidadeDestino, 'Hospital Y');
        $this->alaOrigem = Ala::query()->create(['hospital_id' => $this->hospitalOrigem->id, 'nome' => 'Pediatria X']);
        $this->alaDestino = Ala::query()->create(['hospital_id' => $this->hospitalDestino->id, 'nome' => 'Pediatria Y']);
        $this->admin = $this->criarUsuario('administrador');
        $this->lider = $this->criarUsuario('voluntario');
        $this->visita = Visita::query()->create([
            'hospital_id'    => $this->hospitalOrigem->id,
            'ala_unidade_id' => $this->alaOrigem->id,
            'criado_por_id'  => $this->lider->id,
            'lider_id'       => $this->lider->id,
            'inicio_em'      => '2026-03-10 10:00:00',
            'fim_em'         => '2026-03-10 12:00:00',
            'tipo'           => VisitaTipo::Hospital,
            'status'         => VisitaStatus::Realizada,
            'origem'         => VisitaOrigem::Sistema,
        ]);
        $this->participar($this->lider, StatusParticipacao::Confirmado);
    }

    public static function statusPermitidos(): array
    {
        return [
            'pendente de relatório' => [VisitaStatus::PendenteRelatorio],
            'realizada'             => [VisitaStatus::Realizada],
            'contabilizada'         => [VisitaStatus::Contabilizada],
            'não contabilizada'     => [VisitaStatus::NaoContabilizada],
        ];
    }

    #[DataProvider('statusPermitidos')]
    public function test_admin_corrige_sem_alterar_status_e_com_agenda_fechada(VisitaStatus $status): void
    {
        $this->visita->update(['status' => $status]);
        $this->criarRelatorio($this->lider);

        $this->assertDatabaseCount('agenda_liberacoes_cidades', 0);

        $this->corrigir()
            ->assertRedirect(route('visitas.edit', $this->visita))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('mensagem_sucesso');

        $visita = $this->visita->fresh();

        $this->assertSame($this->hospitalDestino->id, $visita->hospital_id);
        $this->assertSame($this->alaDestino->id, $visita->ala_unidade_id);
        $this->assertSame($status, $visita->status);
    }

    #[DataProvider('statusBloqueados')]
    public function test_bloqueia_visita_cancelada_ou_agendada(VisitaStatus $status): void
    {
        $this->visita->update(['status' => $status]);

        $this->corrigir()->assertSessionHasErrors('geral');

        $this->assertNadaAlterado();
        $this->actingAs($this->admin)
            ->get(route('visitas.edit', $this->visita))
            ->assertInertia(fn (Assert $page) => $page->missing('correcao_localizacao'));
    }

    public static function statusBloqueados(): array
    {
        return [
            'cancelada' => [VisitaStatus::Cancelada],
            'agendada'  => [VisitaStatus::Agendada],
        ];
    }

    public function test_lider_e_demais_cargos_nao_corrigem_nem_em_requisicao_direta(): void
    {
        $usuarios = [
            $this->lider,
            $this->criarUsuario('diretor'),
            $this->criarUsuario('coordenador_geral'),
            $this->criarUsuario('coordenador_local'),
        ];

        foreach ($usuarios as $usuario) {
            $this->corrigir([], $usuario)->assertForbidden();
            $this->actingAs($usuario)
                ->get(route('visitas.edit', $this->visita))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->missing('correcao_localizacao'));
        }

        $this->assertNadaAlterado();
    }

    public function test_rejeita_hospital_invalido_ala_incompativel_e_motivo_ausente(): void
    {
        $inativo = $this->criarHospital($this->cidadeDestino, 'Hospital inativo', false);

        $this->corrigir(['hospital_id' => $inativo->id, 'ala_unidade_id' => null])->assertSessionHasErrors('hospital_id');
        $this->corrigir(['hospital_id' => 999999])->assertSessionHasErrors('hospital_id');
        $this->corrigir(['hospital_id' => null])->assertSessionHasErrors('hospital_id');
        $this->corrigir(['ala_unidade_id' => $this->alaOrigem->id])->assertSessionHasErrors('ala_unidade_id');
        $this->corrigir(['motivo' => ''])->assertSessionHasErrors('motivo');

        $this->assertNadaAlterado();
    }

    public function test_rejeita_localizacao_igual_a_atual(): void
    {
        $this->corrigir([
            'hospital_id'    => $this->hospitalOrigem->id,
            'ala_unidade_id' => $this->alaOrigem->id,
        ])->assertSessionHasErrors('geral');

        $this->assertNadaAlterado();
    }

    public function test_exige_revisao_de_todos_os_relatorios_incompativeis(): void
    {
        $primeiro = $this->criarRelatorio($this->lider, $this->alaOrigem);
        $segundo = $this->criarRelatorio($this->criarUsuario('voluntario'), $this->alaOrigem);
        $semAla = $this->criarRelatorio($this->lider);
        $revisaoPrimeiro = ['id' => $primeiro->id, 'ala_unidade_id' => $this->alaDestino->id, 'remover_ala' => false];

        $this->corrigir()->assertSessionHasErrors('geral');
        $this->corrigir(['relatorios' => [$revisaoPrimeiro]])->assertSessionHasErrors('geral');
        $this->corrigir(['relatorios' => [
            $revisaoPrimeiro,
            ['id' => $segundo->id, 'ala_unidade_id' => null, 'remover_ala' => false],
        ]])->assertSessionHasErrors('relatorios.1.ala_unidade_id');
        $this->corrigir(['relatorios' => [
            $revisaoPrimeiro,
            ['id' => $segundo->id, 'ala_unidade_id' => $this->alaOrigem->id, 'remover_ala' => false],
        ]])->assertSessionHasErrors('relatorios.1.ala_unidade_id');
        $this->corrigir(['relatorios' => [
            $revisaoPrimeiro,
            ['id' => $segundo->id, 'ala_unidade_id' => null, 'remover_ala' => true],
            ['id' => $semAla->id, 'ala_unidade_id' => $this->alaDestino->id, 'remover_ala' => false],
        ]])->assertSessionHasErrors('geral');

        $this->assertNadaAlterado();
        $this->assertSame($this->alaOrigem->id, $primeiro->fresh()->ala_unidade_id);
        $this->assertSame($this->alaOrigem->id, $segundo->fresh()->ala_unidade_id);
        $this->assertNull($semAla->fresh()->ala_unidade_id);
    }

    public function test_corrige_alas_dos_relatorios_e_registra_auditoria(): void
    {
        $outroAutor = $this->criarUsuario('voluntario');
        $primeiro = $this->criarRelatorio($this->lider, $this->alaOrigem);
        $segundo = $this->criarRelatorio($outroAutor, $this->alaOrigem);

        $this->corrigir(['relatorios' => [
            ['id' => $primeiro->id, 'ala_unidade_id' => $this->alaDestino->id, 'remover_ala' => false],
            ['id' => $segundo->id, 'ala_unidade_id' => null, 'remover_ala' => true],
        ]])->assertSessionHasNoErrors();

        $this->assertSame($this->alaDestino->id, $primeiro->fresh()->ala_unidade_id);
        $this->assertNull($segundo->fresh()->ala_unidade_id);

        $correcao = VisitaCorrecaoLocalizacao::query()->sole();
        $alaOrigem = ['id' => $this->alaOrigem->id, 'nome' => 'Pediatria X'];
        $alaDestino = ['id' => $this->alaDestino->id, 'nome' => 'Pediatria Y'];

        $this->assertSame($this->visita->id, $correcao->visita_id);
        $this->assertSame($this->admin->id, $correcao->administrador_id);
        $this->assertSame(self::MOTIVO, $correcao->motivo);
        $this->assertNotNull($correcao->created_at);
        $this->assertEquals([
            'hospital'   => ['id' => $this->hospitalOrigem->id, 'nome' => 'Hospital X'],
            'ala'        => $alaOrigem,
            'relatorios' => [['id' => $primeiro->id, 'ala' => $alaOrigem], ['id' => $segundo->id, 'ala' => $alaOrigem]],
        ], $correcao->dados_anteriores);
        $this->assertEquals([
            'hospital'   => ['id' => $this->hospitalDestino->id, 'nome' => 'Hospital Y'],
            'ala'        => $alaDestino,
            'relatorios' => [['id' => $primeiro->id, 'ala' => $alaDestino], ['id' => $segundo->id, 'ala' => null]],
        ], $correcao->dados_posteriores);

        $this->actingAs($this->admin)
            ->get(route('visitas.edit', $this->visita))
            ->assertInertia(fn (Assert $page) => $page
                ->has('correcao_localizacao.correcoes', 1)
                ->where('correcao_localizacao.correcoes.0.administrador.name', $this->admin->name)
                ->has('correcao_localizacao.relatorios', 2));
    }

    public function test_preserva_visita_relatorios_participantes_e_ajustes_sem_notificar(): void
    {
        Notification::fake();

        $this->participar($this->criarUsuario('voluntario'), StatusParticipacao::Falta);
        $this->visita->participantes()->where('voluntario_id', $this->lider->id)->update(['status_participacao' => StatusParticipacao::Cancelado]);
        $relatorio = $this->criarRelatorio($this->lider, $this->alaOrigem, true);
        VisitaAjusteContabilizacao::query()->create([
            'visita_id'        => $this->visita->id,
            'voluntario_id'    => $this->lider->id,
            'relatorio_id'     => $relatorio->id,
            'administrador_id' => $this->admin->id,
            'tipo'             => TipoAjusteContabilizacao::AceiteRelatorioForaPrazo,
            'justificativa'    => 'Aceite anterior à correção.',
        ]);
        $ignorados = ['hospital_id', 'ala_unidade_id', 'updated_at'];
        $visitaAntes = collect($this->visita->fresh()->getAttributes())->except($ignorados)->all();
        $relatorioAntes = collect($relatorio->fresh()->getAttributes())->except($ignorados)->all();
        $participantesAntes = VisitaParticipante::query()->orderBy('id')->get()->toArray();
        $ajustesAntes = VisitaAjusteContabilizacao::query()->get()->toArray();

        $this->travel(5)->days();
        $this->corrigir(['relatorios' => [
            ['id' => $relatorio->id, 'ala_unidade_id' => $this->alaDestino->id, 'remover_ala' => false],
        ]])->assertSessionHasNoErrors();

        $this->assertSame($visitaAntes, collect($this->visita->fresh()->getAttributes())->except($ignorados)->all());
        $this->assertSame($relatorioAntes, collect($relatorio->fresh()->getAttributes())->except($ignorados)->all());
        $this->assertSame($participantesAntes, VisitaParticipante::query()->orderBy('id')->get()->toArray());
        $this->assertSame($ajustesAntes, VisitaAjusteContabilizacao::query()->get()->toArray());
        $this->assertDatabaseCount('visitas', 1);
        Notification::assertNothingSent();
    }

    public function test_falha_na_auditoria_desfaz_toda_a_correcao(): void
    {
        $relatorio = $this->criarRelatorio($this->lider, $this->alaOrigem);
        VisitaCorrecaoLocalizacao::creating(fn () => throw new \RuntimeException('Falha simulada'));

        $resposta = $this->corrigir(['relatorios' => [
            ['id' => $relatorio->id, 'ala_unidade_id' => $this->alaDestino->id, 'remover_ala' => false],
        ]]);

        $resposta->assertSessionHasErrors(['geral' => 'Não foi possível corrigir a localização. Nenhuma alteração foi salva.']);
        $this->assertNadaAlterado();
        $this->assertSame($this->alaOrigem->id, $relatorio->fresh()->ala_unidade_id);
    }

    public function test_dashboard_metas_calendario_e_pdf_refletem_a_correcao_sem_duplicar(): void
    {
        $relatorio = $this->criarRelatorio($this->lider);
        foreach ([$this->hospitalOrigem, $this->hospitalDestino] as $hospital) {
            MetaMensalHospital::query()->create(['hospital_id' => $hospital->id, 'ano' => 2026, 'mes' => 3, 'quantidade' => 4, 'periodicidade' => 'mensal']);
        }

        $this->assertIndicadores($this->cidadeOrigem, $this->hospitalOrigem, 1);
        $this->assertIndicadores($this->cidadeDestino, $this->hospitalDestino, 0);
        $this->assertContabilizacaoIndividual();

        $this->corrigir()->assertSessionHasNoErrors();

        $this->assertIndicadores($this->cidadeOrigem, $this->hospitalOrigem, 0);
        $this->assertIndicadores($this->cidadeDestino, $this->hospitalDestino, 1);
        $this->assertContabilizacaoIndividual();

        $visita = $this->visita->fresh();
        $this->view('pdf.visita.relatorio', ['visita' => $visita, 'relatorio' => $relatorio->fresh()])
            ->assertSee('Hospital Y')
            ->assertSee('Pediatria Y')
            ->assertDontSee('Hospital X');
    }

    private function assertIndicadores(Cidade $cidade, Hospital $hospital, int $total): void
    {
        $filtros = ['mes_inicio' => '2026-03', 'mes_fim' => '2026-03', 'cidade_id' => $cidade->id, 'hospital_id' => $hospital->id, 'ala_id' => null];
        $dashboard = app(DashboardHospitalQueries::class)->index($filtros);
        $metas = app(MetaService::class)->index($cidade->id, '2026-03');

        $this->assertSame($total, (int) $dashboard['indicadores']->total_visitas);
        $this->assertSame($total, $metas[0]['planejadas_mes']);
        $this->actingAs($this->admin)
            ->get(route('visitas.index', ['mes' => '2026-03', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page->has('visitas', $total));
    }

    private function assertContabilizacaoIndividual(): void
    {
        $this->actingAs($this->admin)
            ->get(route('dashboards.visitas-por-participante', [
                'periodo_tipo' => 'mes', 'ano' => 2026, 'mes' => 3, 'participante_id' => $this->lider->id,
            ]))
            ->assertInertia(fn (Assert $page) => $page->where('participantes.data.0.visitas_validas', 1));
    }

    private function assertNadaAlterado(): void
    {
        $visita = $this->visita->fresh();

        $this->assertSame($this->hospitalOrigem->id, $visita->hospital_id);
        $this->assertSame($this->alaOrigem->id, $visita->ala_unidade_id);
        $this->assertDatabaseCount('visitas_correcoes_localizacao', 0);
    }

    private function corrigir(array $dados = [], ?User $usuario = null): \Illuminate\Testing\TestResponse
    {
        $payload = [
            'hospital_id'    => $this->hospitalDestino->id,
            'ala_unidade_id' => $this->alaDestino->id,
            'motivo'         => self::MOTIVO,
            'relatorios'     => [],
            ...$dados,
        ];

        return $this->actingAs($usuario ?? $this->admin)
            ->from(route('visitas.edit', $this->visita))
            ->post(route('visitas.correcoes-localizacao.store', $this->visita), $payload);
    }

    private function criarRelatorio(User $autor, ?Ala $ala = null, bool $foraDoPrazo = false): VisitaRelatorio
    {
        return VisitaRelatorio::query()->create([
            'visita_id'          => $this->visita->id,
            'autor_id'           => $autor->id,
            'tipo_relatorio'     => TipoRelatorio::Geral,
            'ala_unidade_id'     => $ala?->id,
            'unidades_visitadas' => 'Pediatria e UTI',
            'resumo'             => 'Resumo original',
            'enviado_em'         => '2026-03-11 09:00:00',
            'fora_do_prazo'      => $foraDoPrazo,
        ]);
    }

    private function participar(User $usuario, StatusParticipacao $status): void
    {
        VisitaParticipante::query()->create([
            'visita_id'           => $this->visita->id,
            'voluntario_id'       => $usuario->id,
            'tipo_participacao'   => TipoParticipacao::Palhaco,
            'papel_na_visita'     => PapelNaVisita::Participante,
            'status_participacao' => $status,
        ]);
    }

    private function criarHospital(Cidade $cidade, string $nome, bool $ativo = true): Hospital
    {
        return Hospital::query()->create([
            'cidade_id' => $cidade->id,
            'nome'      => $nome,
            'cnpj'      => (string) random_int(10000000000000, 99999999999999),
            'endereco'  => 'Rua 1',
            'telefone'  => '51999999999',
            'email'     => 'hospital@teste.com',
            'ativo'     => $ativo,
        ]);
    }

    private function criarUsuario(string $cargoSlug): User
    {
        $cargo = Cargo::query()->firstOrCreate(['slug' => $cargoSlug], ['nome' => $cargoSlug]);
        $voluntario = Voluntario::query()->create([
            'nome_completo'    => uniqid('Voluntário '),
            'email'            => uniqid('vol_').'@teste.com',
            'cidade_base_id'   => $this->cidadeOrigem->id,
            'data_entrada_ong' => '2025-01-01',
            'status'           => User::STATUS_ATIVO,
        ]);
        $user = User::factory()->create(['voluntario_id' => $voluntario->id, 'status' => User::STATUS_ATIVO]);
        $user->cargos()->attach($cargo);

        return $user->fresh();
    }
}
