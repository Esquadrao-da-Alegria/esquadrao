<?php

namespace Tests\Unit\Visita\Relatorio;

use App\Models\Visita;
use App\Services\Visita\Relatorio\Prazo\Service as PrazoService;
use Carbon\Carbon;
use Tests\TestCase;

class PrazoTest extends TestCase
{
    private PrazoService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new PrazoService();
    }

    public function test_visita_de_manha_tem_prazo_ate_fim_do_segundo_dia(): void
    {
        $this->assertSame('2026-06-17 23:59:59', $this->service->prazoEm('2026-06-15 09:00:00')->format('Y-m-d H:i:s'));
    }

    public function test_visita_noturna_tem_o_mesmo_prazo_da_visita_de_manha(): void
    {
        $this->assertSame('2026-06-17 23:59:59', $this->service->prazoEm('2026-06-15 22:00:00')->format('Y-m-d H:i:s'));
    }

    public function test_limite_inclusivo_ate_23_59_59(): void
    {
        $visita = $this->visita('2026-06-15 22:00:00');

        $this->assertFalse($this->service->foraDoPrazo($visita, Carbon::parse('2026-06-17 23:59:59')));
        $this->assertTrue($this->service->foraDoPrazo($visita, Carbon::parse('2026-06-18 00:00:00')));
    }

    public function test_nao_considera_48_horas_exatas(): void
    {
        $visita = $this->visita('2026-06-15 09:00:00');

        $this->assertFalse($this->service->foraDoPrazo($visita, Carbon::parse('2026-06-17 09:00:01')));
        $this->assertFalse($this->service->foraDoPrazo($visita, Carbon::parse('2026-06-17 20:00:00')));
    }

    public function test_virada_de_mes(): void
    {
        $this->assertSame('2026-02-01 23:59:59', $this->service->prazoEm('2026-01-30 18:00:00')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-02 23:59:59', $this->service->prazoEm('2026-02-28 10:00:00')->format('Y-m-d H:i:s'));
    }

    public function test_virada_de_ano(): void
    {
        $this->assertSame('2027-01-01 23:59:59', $this->service->prazoEm('2026-12-30 10:00:00')->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-02 23:59:59', $this->service->prazoEm('2026-12-31 23:00:00')->format('Y-m-d H:i:s'));
    }

    public function test_sabado_e_domingo_contam_normalmente(): void
    {
        $this->assertSame('2026-06-21 23:59:59', $this->service->prazoEm('2026-06-19 10:00:00')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-22 23:59:59', $this->service->prazoEm('2026-06-20 10:00:00')->format('Y-m-d H:i:s'));
    }

    public function test_usa_data_local_de_sao_paulo_independente_do_timezone_informado(): void
    {
        $fimEmUtc = Carbon::parse('2026-06-16 01:00:00', 'UTC');
        $visita   = $this->visita('2026-06-15 22:00:00');

        $this->assertSame('2026-06-17 23:59:59', $this->service->prazoEm($fimEmUtc)->format('Y-m-d H:i:s'));
        $this->assertSame('America/Sao_Paulo', $this->service->prazoEm($fimEmUtc)->getTimezone()->getName());
        $this->assertFalse($this->service->foraDoPrazo($visita, Carbon::parse('2026-06-18 02:59:59', 'UTC')));
        $this->assertTrue($this->service->foraDoPrazo($visita, Carbon::parse('2026-06-18 03:00:00', 'UTC')));
    }

    public function test_visita_retroativa_conta_a_partir_da_data_do_cadastro(): void
    {
        $visita = $this->visita('2026-07-15 12:00:00', '2026-08-14 21:00:00');

        $this->assertSame('2026-08-16 23:59:59', $this->service->prazoEm($visita->fim_em, $visita->created_at)->format('Y-m-d H:i:s'));
        $this->assertFalse($this->service->foraDoPrazo($visita, Carbon::parse('2026-08-16 23:59:59')));
        $this->assertTrue($this->service->foraDoPrazo($visita, Carbon::parse('2026-08-17 00:00:00')));
    }

    public function test_cadastro_antes_da_visita_usa_data_da_visita(): void
    {
        $visita = $this->visita('2026-06-15 12:00:00', '2026-06-01 10:00:00');

        $this->assertSame('2026-06-17 23:59:59', $this->service->prazoEm($visita->fim_em, $visita->created_at)->format('Y-m-d H:i:s'));
    }

    private function visita(string $fimEm, ?string $criadoEm = null): Visita
    {
        return (new Visita())->forceFill([
            'fim_em'     => $fimEm,
            'created_at' => $criadoEm ?? '2026-01-01 00:00:00',
        ]);
    }
}
