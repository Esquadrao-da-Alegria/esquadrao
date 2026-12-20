<?php

namespace Tests\Feature\Visita;

use App\Enums\VisitaOrigem;
use App\Enums\VisitaStatus;
use App\Enums\VisitaTipo;
use App\Models\Ala;
use App\Models\Cidade;
use App\Models\Estado;
use App\Models\Hospital;
use App\Models\MetaMensalHospital;
use App\Models\MetaPeriodoHospital;
use App\Models\MetaPadraoHospital;
use App\Models\MetaSemanalHospital;
use App\Models\User;
use App\Models\Visita;
use App\Models\Voluntario;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VisitaMetaAcompanhamentoTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_mensal_conta_visitas_do_mes_sem_contar_canceladas(): void
    {
        Carbon::setTestNow(Carbon::create(2028, 2, 15, 12));
        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');
        MetaMensalHospital::query()->create([
            'hospital_id' => $hospital->id, 'ano' => 2028, 'mes' => 2,
            'quantidade' => 4, 'periodicidade' => 'mensal',
        ]);
        foreach (['2028-02-01', '2028-02-15', '2028-02-16'] as $dia) {
            $this->criarVisita($hospital, $user, $dia . ' 10:00:00', VisitaStatus::Agendada);
        }
        $this->criarVisita($hospital, $user, '2028-02-29 10:00:00', VisitaStatus::Cancelada);
        $this->criarVisita($hospital, $user, '2028-03-01 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)->get(route('visitas.index', ['mes' => '2028-02', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('acompanhamentoMetas', 1)
                ->where('acompanhamentoMetas.0.periodicidade', 'mensal')
                ->where('acompanhamentoMetas.0.meta_periodo', null)
                ->where('acompanhamentoMetas.0.planejadas_mes', 3)
                ->where('acompanhamentoMetas.0.faltam_mes', 1));

        $this->criarVisita($hospital, $user, '2028-02-29 12:00:00', VisitaStatus::Realizada);
        $this->actingAs($user)->get(route('visitas.index', ['mes' => '2028-02', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page->has('acompanhamentoMetas', 0));
    }

    public function test_meta_mensal_zero_e_ausencia_de_meta_nao_geram_pendencias(): void
    {
        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Zero');
        $this->criarHospital($cidade, 'Hospital Sem Meta');
        MetaMensalHospital::query()->create([
            'hospital_id' => $hospital->id, 'ano' => 2026, 'mes' => 9,
            'quantidade' => 0, 'periodicidade' => 'mensal',
        ]);

        $this->actingAs($user)->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page->has('acompanhamentoMetas', 0));
        $this->assertDatabaseHas('metas_mensais_hospitais', ['hospital_id' => $hospital->id, 'quantidade' => 0]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_exibe_saldo_da_meta_com_visitas_agendadas_e_realizadas_da_cidade(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $outraCidade = $this->criarCidade('Canoas');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');
        $ala = Ala::query()->create(['hospital_id' => $hospital->id, 'nome' => 'Pediatria']);
        $hospitalOutraCidade = $this->criarHospital($outraCidade, 'Hospital Externo');

        MetaMensalHospital::query()->create([
            'hospital_id' => $hospital->id,
            'ano'         => 2026,
            'mes'         => 9,
            'quantidade'  => 4,
        ]);
        MetaSemanalHospital::query()->create([
            'hospital_id'    => $hospital->id,
            'ala_unidade_id' => $ala->id,
            'ano'            => 2026,
            'mes'            => 9,
            'semana'         => 1,
            'quantidade'     => 3,
        ]);
        MetaMensalHospital::query()->create([
            'hospital_id' => $hospitalOutraCidade->id,
            'ano'         => 2026,
            'mes'         => 9,
            'quantidade'  => 2,
        ]);

        $this->criarVisita($hospital, $user, '2026-09-02 10:00:00', VisitaStatus::Agendada, $ala);
        $this->criarVisita($hospital, $user, '2026-09-03 10:00:00', VisitaStatus::Realizada, $ala);
        $this->criarVisita($hospital, $user, '2026-09-04 10:00:00', VisitaStatus::Cancelada, $ala);
        $this->criarVisita($hospitalOutraCidade, $user, '2026-09-02 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('acompanhamentoMetas', 1)
                ->where('acompanhamentoMetas.0.hospital', 'Hospital Central')
                ->where('acompanhamentoMetas.0.ala', 'Pediatria')
                ->where('acompanhamentoMetas.0.periodicidade', 'semanal')
                ->where('acompanhamentoMetas.0.periodo', 1)
                ->where('acompanhamentoMetas.0.sigla_periodo', 'S')
                ->where('acompanhamentoMetas.0.meta_periodo', 3)
                ->where('acompanhamentoMetas.0.planejadas_periodo', 2)
                ->where('acompanhamentoMetas.0.meta_mensal', 4)
                ->where('acompanhamentoMetas.0.planejadas_mes', 2)
            );
    }

    public function test_mes_futuro_usa_primeira_semana_ainda_nao_contemplada(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');

        MetaMensalHospital::query()->create([
            'hospital_id' => $hospital->id,
            'ano'         => 2026,
            'mes'         => 10,
            'quantidade'  => 3,
        ]);
        foreach ([1 => 1, 2 => 2] as $semana => $quantidade) {
            MetaSemanalHospital::query()->create([
                'hospital_id'    => $hospital->id,
                'ala_unidade_id' => null,
                'ano'            => 2026,
                'mes'            => 10,
                'semana'         => $semana,
                'quantidade'     => $quantidade,
            ]);
        }
        $this->criarVisita($hospital, $user, '2026-10-02 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-10', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('acompanhamentoMetas', 1)
                ->where('acompanhamentoMetas.0.periodo', 2)
                ->where('acompanhamentoMetas.0.meta_periodo', 2)
                ->where('acompanhamentoMetas.0.planejadas_periodo', 0)
            );
    }

    public function test_exibe_meta_quinzenal_com_visitas_das_duas_quinzenas_separadas(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');

        MetaMensalHospital::query()->create([
            'hospital_id'   => $hospital->id,
            'ano'           => 2026,
            'mes'           => 9,
            'quantidade'    => 4,
            'periodicidade' => 'quinzenal',
        ]);
        MetaPeriodoHospital::query()->create([
            'hospital_id' => $hospital->id,
            'ano'         => 2026,
            'mes'         => 9,
            'periodo'     => 1,
            'quantidade'  => 2,
        ]);
        MetaPeriodoHospital::query()->create([
            'hospital_id' => $hospital->id,
            'ano'         => 2026,
            'mes'         => 9,
            'periodo'     => 2,
            'quantidade'  => 2,
        ]);
        $this->criarVisita($hospital, $user, '2026-09-15 10:00:00', VisitaStatus::Agendada);
        $this->criarVisita($hospital, $user, '2026-09-16 10:00:00', VisitaStatus::Realizada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('acompanhamentoMetas', 1)
                ->where('acompanhamentoMetas.0.periodicidade', 'quinzenal')
                ->where('acompanhamentoMetas.0.periodo', 2)
                ->where('acompanhamentoMetas.0.sigla_periodo', 'Q')
                ->where('acompanhamentoMetas.0.meta_periodo', 2)
                ->where('acompanhamentoMetas.0.planejadas_periodo', 1)
                ->where('acompanhamentoMetas.0.planejadas_mes', 2)
            );
    }

    public function test_calendario_combina_metas_por_periodo_com_metas_semanais_legadas(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospitalNovo = $this->criarHospital($cidade, 'Hospital Novo');
        $hospitalLegado = $this->criarHospital($cidade, 'Hospital Legado');

        MetaMensalHospital::query()->create([
            'hospital_id' => $hospitalNovo->id,
            'ano' => 2026,
            'mes' => 9,
            'quantidade' => 1,
            'periodicidade' => 'semanal',
        ]);
        MetaPeriodoHospital::query()->create([
            'hospital_id' => $hospitalNovo->id,
            'ano' => 2026,
            'mes' => 9,
            'periodo' => 1,
            'quantidade' => 1,
        ]);
        MetaMensalHospital::query()->create([
            'hospital_id' => $hospitalLegado->id,
            'ano' => 2026,
            'mes' => 9,
            'quantidade' => 1,
            'periodicidade' => 'semanal',
        ]);
        MetaSemanalHospital::query()->create([
            'hospital_id' => $hospitalLegado->id,
            'ano' => 2026,
            'mes' => 9,
            'semana' => 1,
            'quantidade' => 1,
        ]);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('acompanhamentoMetas', 2)
                ->where('acompanhamentoMetas.0.hospital', 'Hospital Legado')
                ->where('acompanhamentoMetas.0.meta_periodo', 1)
                ->where('acompanhamentoMetas.1.hospital', 'Hospital Novo')
            );
    }

    public function test_calendario_usa_meta_padrao_quando_o_mes_nao_tem_configuracao_propria(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 20, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');
        $padrao = MetaPadraoHospital::query()->create([
            'hospital_id' => $hospital->id,
            'quantidade' => 2,
            'periodicidade' => 'quinzenal',
            'metas_por_ala' => false,
        ]);
        $padrao->periodos()->createMany([
            ['periodo' => 1, 'quantidade' => 1],
            ['periodo' => 2, 'quantidade' => 1],
        ]);
        $this->criarVisita($hospital, $user, '2026-09-16 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('acompanhamentoMetas', 1)
                ->where('acompanhamentoMetas.0.periodicidade', 'quinzenal')
                ->where('acompanhamentoMetas.0.planejadas_mes', 1)
                ->where('acompanhamentoMetas.0.meta_mensal', 2));
    }

    public function test_cobertura_mostra_todos_os_periodos_do_hospital_semanal_com_meta_parcial(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');

        MetaMensalHospital::query()->create([
            'hospital_id'   => $hospital->id,
            'ano'           => 2026,
            'mes'           => 9,
            'quantidade'    => 6,
            'periodicidade' => 'semanal',
        ]);
        foreach ([1 => 1, 2 => 2, 3 => 1, 4 => 1] as $periodo => $quantidade) {
            MetaPeriodoHospital::query()->create([
                'hospital_id' => $hospital->id,
                'ano'         => 2026,
                'mes'         => 9,
                'periodo'     => $periodo,
                'quantidade'  => $quantidade,
            ]);
        }
        $this->criarVisita($hospital, $user, '2026-09-08 10:00:00', VisitaStatus::Agendada);
        $this->criarVisita($hospital, $user, '2026-09-15 10:00:00', VisitaStatus::Agendada);
        $primeiraVisitaSemana4 = $this->criarVisita($hospital, $user, '2026-09-21 10:00:00', VisitaStatus::Agendada);
        $segundaVisitaSemana4 = $this->criarVisita($hospital, $user, '2026-09-23 10:00:00', VisitaStatus::Realizada);
        $this->criarVisita($hospital, $user, '2026-09-24 10:00:00', VisitaStatus::Cancelada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('coberturaMetas', 1)
                ->where('coberturaMetas.0.hospital', 'Hospital Central')
                ->where('coberturaMetas.0.periodicidade', 'semanal')
                ->where('coberturaMetas.0.meta_mensal', 6)
                ->where('coberturaMetas.0.planejadas_mes', 4)
                ->where('coberturaMetas.0.saldo_mes', -2)
                ->has('coberturaMetas.0.periodos', 5)
                ->where('coberturaMetas.0.periodos.0.linhas.0.situacao', 'sem_cobertura')
                ->where('coberturaMetas.0.periodos.0.linhas.0.saldo', -1)
                ->where('coberturaMetas.0.periodos.1.linhas.0.situacao', 'parcial')
                ->where('coberturaMetas.0.periodos.1.linhas.0.planejadas', 1)
                ->where('coberturaMetas.0.periodos.2.linhas.0.situacao', 'completa')
                ->where('coberturaMetas.0.periodos.2.linhas.0.saldo', 0)
                ->where('coberturaMetas.0.periodos.3.titulo', 'Semana 4')
                ->where('coberturaMetas.0.periodos.3.linhas.0.ala', 'Todas as alas')
                ->where('coberturaMetas.0.periodos.3.linhas.0.situacao', 'acima_meta')
                ->where('coberturaMetas.0.periodos.3.linhas.0.saldo', 1)
                ->where('coberturaMetas.0.periodos.3.linhas.0.visita_ids', [
                    $primeiraVisitaSemana4->id,
                    $segundaVisitaSemana4->id,
                ])
                ->where('coberturaMetas.0.periodos.4.linhas.0.meta', null)
                ->where('coberturaMetas.0.periodos.4.linhas.0.situacao', null)
            );
    }

    public function test_cobertura_diferencia_meta_ausente_de_meta_zero_e_mostra_visitas_sem_ala(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospital = $this->criarHospital($cidade, 'Hospital Central');
        $pediatria = Ala::query()->create(['hospital_id' => $hospital->id, 'nome' => 'Pediatria']);
        $uti = Ala::query()->create(['hospital_id' => $hospital->id, 'nome' => 'UTI']);

        MetaMensalHospital::query()->create([
            'hospital_id'   => $hospital->id,
            'ano'           => 2026,
            'mes'           => 9,
            'quantidade'    => 1,
            'periodicidade' => 'semanal',
        ]);
        foreach ([$uti->id => 1, $pediatria->id => 0] as $alaId => $quantidade) {
            MetaPeriodoHospital::query()->create([
                'hospital_id'    => $hospital->id,
                'ala_unidade_id' => $alaId,
                'ano'            => 2026,
                'mes'            => 9,
                'periodo'        => 1,
                'quantidade'     => $quantidade,
            ]);
        }
        $visitaPediatria = $this->criarVisita($hospital, $user, '2026-09-02 10:00:00', VisitaStatus::Agendada, $pediatria);
        $visitaSemAla = $this->criarVisita($hospital, $user, '2026-09-03 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('coberturaMetas.0.planejadas_mes', 2)
                ->where('coberturaMetas.0.saldo_mes', 1)
                ->has('coberturaMetas.0.periodos.0.linhas', 3)
                ->where('coberturaMetas.0.periodos.0.linhas.0.ala', 'Pediatria')
                ->where('coberturaMetas.0.periodos.0.linhas.0.meta', 0)
                ->where('coberturaMetas.0.periodos.0.linhas.0.situacao', 'acima_meta')
                ->where('coberturaMetas.0.periodos.0.linhas.0.visita_ids', [$visitaPediatria->id])
                ->where('coberturaMetas.0.periodos.0.linhas.1.ala', 'UTI')
                ->where('coberturaMetas.0.periodos.0.linhas.1.situacao', 'sem_cobertura')
                ->where('coberturaMetas.0.periodos.0.linhas.2.ala_id', null)
                ->where('coberturaMetas.0.periodos.0.linhas.2.ala', 'Sem ala')
                ->where('coberturaMetas.0.periodos.0.linhas.2.meta', null)
                ->where('coberturaMetas.0.periodos.0.linhas.2.visita_ids', [$visitaSemAla->id])
                ->has('coberturaMetas.0.periodos.1.linhas', 1)
                ->where('coberturaMetas.0.periodos.1.linhas.0.meta', null)
                ->where('coberturaMetas.0.periodos.1.linhas.0.situacao', null)
            );
    }

    public function test_cobertura_separa_quinzenas_e_meses_e_usa_meta_padrao(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $user = $this->criarUsuario($cidade->id);
        $hospitalQuinzenal = $this->criarHospital($cidade, 'Hospital Quinzenal');
        $hospitalMensal = $this->criarHospital($cidade, 'Hospital Mensal');

        MetaMensalHospital::query()->create([
            'hospital_id'   => $hospitalQuinzenal->id,
            'ano'           => 2026,
            'mes'           => 9,
            'quantidade'    => 2,
            'periodicidade' => 'quinzenal',
        ]);
        foreach ([1, 2] as $periodo) {
            MetaPeriodoHospital::query()->create([
                'hospital_id' => $hospitalQuinzenal->id,
                'ano'         => 2026,
                'mes'         => 9,
                'periodo'     => $periodo,
                'quantidade'  => 1,
            ]);
        }
        MetaPadraoHospital::query()->create([
            'hospital_id'   => $hospitalMensal->id,
            'quantidade'    => 3,
            'periodicidade' => 'mensal',
            'metas_por_ala' => false,
        ]);

        $visitaDia15 = $this->criarVisita($hospitalQuinzenal, $user, '2026-09-15 10:00:00', VisitaStatus::Agendada);
        $visitaDia16 = $this->criarVisita($hospitalQuinzenal, $user, '2026-09-16 10:00:00', VisitaStatus::Agendada);
        $this->criarVisita($hospitalMensal, $user, '2026-08-31 10:00:00', VisitaStatus::Realizada);
        $visitaDia30 = $this->criarVisita($hospitalMensal, $user, '2026-09-30 10:00:00', VisitaStatus::Agendada);
        $this->criarVisita($hospitalMensal, $user, '2026-10-01 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('coberturaMetas', 2)
                ->where('coberturaMetas.0.hospital', 'Hospital Mensal')
                ->where('coberturaMetas.0.periodicidade', 'mensal')
                ->where('coberturaMetas.0.meta_mensal', 3)
                ->where('coberturaMetas.0.planejadas_mes', 1)
                ->has('coberturaMetas.0.periodos', 1)
                ->where('coberturaMetas.0.periodos.0.dia_inicio', 1)
                ->where('coberturaMetas.0.periodos.0.dia_fim', 30)
                ->where('coberturaMetas.0.periodos.0.linhas.0.meta', 3)
                ->where('coberturaMetas.0.periodos.0.linhas.0.situacao', 'parcial')
                ->where('coberturaMetas.0.periodos.0.linhas.0.visita_ids', [$visitaDia30->id])
                ->where('coberturaMetas.1.hospital', 'Hospital Quinzenal')
                ->has('coberturaMetas.1.periodos', 2)
                ->where('coberturaMetas.1.periodos.0.dia_fim', 15)
                ->where('coberturaMetas.1.periodos.0.linhas.0.situacao', 'completa')
                ->where('coberturaMetas.1.periodos.0.linhas.0.visita_ids', [$visitaDia15->id])
                ->where('coberturaMetas.1.periodos.1.dia_inicio', 16)
                ->where('coberturaMetas.1.periodos.1.linhas.0.situacao', 'completa')
                ->where('coberturaMetas.1.periodos.1.linhas.0.visita_ids', [$visitaDia16->id])
            );
    }

    public function test_cobertura_mostra_somente_hospitais_com_meta_da_cidade_selecionada(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 2, 12));

        $cidade = $this->criarCidade('Porto Alegre');
        $outraCidade = $this->criarCidade('Canoas');
        $user = $this->criarUsuario($cidade->id);
        $hospitalComMeta = $this->criarHospital($cidade, 'Hospital Com Meta');
        $hospitalSemMeta = $this->criarHospital($cidade, 'Hospital Sem Meta');
        $hospitalOutraCidade = $this->criarHospital($outraCidade, 'Hospital Outra Cidade');

        foreach ([$hospitalComMeta, $hospitalOutraCidade] as $hospital) {
            MetaMensalHospital::query()->create([
                'hospital_id'   => $hospital->id,
                'ano'           => 2026,
                'mes'           => 9,
                'quantidade'    => 1,
                'periodicidade' => 'mensal',
            ]);
        }
        $this->criarVisita($hospitalSemMeta, $user, '2026-09-10 10:00:00', VisitaStatus::Agendada);

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('coberturaMetas', 1)
                ->where('coberturaMetas.0.hospital', 'Hospital Com Meta')
                ->where('coberturaMetas.0.periodos.0.linhas.0.situacao', 'sem_cobertura'));

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-10', 'cidade_id' => $cidade->id]))
            ->assertInertia(fn (Assert $page) => $page->has('coberturaMetas', 0));

        $this->actingAs($user)
            ->get(route('visitas.index', ['mes' => '2026-09', 'cidade_id' => 'todas']))
            ->assertInertia(fn (Assert $page) => $page->has('coberturaMetas', 0));
    }

    private function criarCidade(string $nome): Cidade
    {
        $estado = Estado::query()->firstOrCreate(['sigla' => 'RS'], ['nome' => 'Rio Grande do Sul']);

        return Cidade::query()->forceCreate([
            'nome'      => $nome,
            'estado_id' => $estado->id,
        ]);
    }

    private function criarUsuario(int $cidadeId): User
    {
        $voluntario = Voluntario::query()->create([
            'nome_completo'  => 'Voluntário Teste',
            'email'          => uniqid('vol_') . '@teste.com',
            'cidade_base_id' => $cidadeId,
            'status'         => User::STATUS_ATIVO,
        ]);

        return User::factory()->create([
            'voluntario_id' => $voluntario->id,
            'status'        => User::STATUS_ATIVO,
        ]);
    }

    private function criarHospital(Cidade $cidade, string $nome): Hospital
    {
        return Hospital::query()->create([
            'cidade_id' => $cidade->id,
            'nome'      => $nome,
            'cnpj'      => (string) random_int(10000000000000, 99999999999999),
            'endereco'  => 'Rua Teste, 1',
            'telefone'  => '51999999999',
            'email'     => uniqid('hospital_') . '@teste.com',
            'ativo'     => true,
        ]);
    }

    private function criarVisita(
        Hospital $hospital,
        User $user,
        string $inicioEm,
        VisitaStatus $status,
        ?Ala $ala = null,
    ): Visita {
        return Visita::query()->create([
            'hospital_id'    => $hospital->id,
            'ala_unidade_id' => $ala?->id,
            'criado_por_id'  => $user->id,
            'lider_id'       => $user->id,
            'inicio_em'      => $inicioEm,
            'fim_em'         => Carbon::parse($inicioEm)->addHours(2),
            'tipo'           => VisitaTipo::Hospital,
            'status'         => $status,
            'origem'         => VisitaOrigem::Sistema,
        ]);
    }
}
