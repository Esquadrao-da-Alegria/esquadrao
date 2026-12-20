<?php

namespace App\Services\Visita\Meta\Cobertura;

// ENUMS
use App\Enums\VisitaStatus;

// HELPERS
use App\Helpers\MetaHospital as MetaHospitalHelper;
use App\Helpers\Visita as VisitaHelper;

// SERVICES
use App\Services\Visita\Meta\Service as MetaService;

// MODELS
use App\Models\Hospital;
use App\Models\MetaMensalHospital;
use App\Models\Visita;

// LIBS EXTERNAS
use Carbon\Carbon;
use Illuminate\Support\Collection;

class Service
{
    public function __construct(
        private MetaService $metaService,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function index(int $cidadeId, string $mes): array
    {
        $referencia = Carbon::createFromFormat('!Y-m', $mes);
        $ano = (int) $referencia->year;
        $numeroMes = (int) $referencia->month;

        $metas = $this->metaService->buscarMetasDoMes($cidadeId, $ano, $numeroMes);
        $metasMensais = $metas['mensais'];
        $metasPeriodos = $metas['periodos'];

        if ($metasMensais->isEmpty()) {
            return [];
        }

        $hospitalIds = $metasMensais->pluck('hospital_id')->all();
        $visitas = $this->buscarVisitas($hospitalIds, $ano, $numeroMes);

        return $metasMensais
            ->map(function (MetaMensalHospital $metaMensal) use ($metasPeriodos, $visitas, $ano, $numeroMes) {
                $metasDoHospital = $metasPeriodos->where('hospital_id', $metaMensal->hospital_id);
                $visitasDoHospital = $visitas->where('hospital_id', $metaMensal->hospital_id);

                return $this->montarHospital($metaMensal, $metasDoHospital, $visitasDoHospital, $ano, $numeroMes);
            })
            ->sortBy('hospital')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int|string>  $hospitalIds
     */
    private function buscarVisitas(array $hospitalIds, int $ano, int $mes): Collection
    {
        $status = [
            VisitaStatus::Agendada->value,
            ...VisitaHelper::statusRealizadasValores(),
        ];

        return Visita::query()
            ->select(['id', 'hospital_id', 'ala_unidade_id', 'inicio_em'])
            ->whereIn('hospital_id', $hospitalIds)
            ->whereYear('inicio_em', $ano)
            ->whereMonth('inicio_em', $mes)
            ->whereIn('status', $status)
            ->orderBy('inicio_em')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function montarHospital(
        MetaMensalHospital $metaMensal,
        Collection $metasPeriodos,
        Collection $visitas,
        int $ano,
        int $mes,
    ): array {
        $hospital = $metaMensal->hospital;
        $periodicidade = $metaMensal->periodicidade ?? 'semanal';
        $metaMensalQuantidade = (int) $metaMensal->quantidade;
        $planejadasMes = $visitas->count();
        $periodosDoMes = MetaHospitalHelper::periodosDoMes($ano, $mes, $periodicidade);

        $periodos = collect($periodosDoMes)
            ->map(function (array $periodo) use ($hospital, $periodicidade, $metaMensalQuantidade, $metasPeriodos, $visitas) {
                $visitasDoPeriodo = $visitas->filter(fn (Visita $visita) => $visita->inicio_em->day >= $periodo['dia_inicio']
                    && $visita->inicio_em->day <= $periodo['dia_fim']);

                if ($periodicidade === 'mensal') {
                    $metaDoMes = (object) [
                        'ala_unidade_id' => null,
                        'quantidade'     => $metaMensalQuantidade,
                    ];
                    $metasDoPeriodo = collect([$metaDoMes]);
                } else {
                    $metasDoPeriodo = $metasPeriodos->where('periodo', $periodo['periodo']);
                }

                $linhas = $this->montarLinhas($hospital, $metasDoPeriodo, $visitasDoPeriodo);

                return [
                    'periodo'    => $periodo['periodo'],
                    'titulo'     => $periodo['titulo'],
                    'dia_inicio' => $periodo['dia_inicio'],
                    'dia_fim'    => $periodo['dia_fim'],
                    'linhas'     => $linhas,
                ];
            })
            ->all();

        return [
            'hospital_id'    => (int) $hospital->id,
            'hospital'       => $hospital->nome,
            'periodicidade'  => $periodicidade,
            'meta_mensal'    => $metaMensalQuantidade,
            'planejadas_mes' => $planejadasMes,
            'saldo_mes'      => $planejadasMes - $metaMensalQuantidade,
            'periodos'       => $periodos,
        ];
    }

    /**
     * Sem meta no período, uma linha cobre todas as visitas. Com metas por ala,
     * alas com visitas e sem meta, e visitas sem ala, também ganham linha.
     *
     * @return array<int, array<string, mixed>>
     */
    private function montarLinhas(Hospital $hospital, Collection $metasDoPeriodo, Collection $visitas): array
    {
        if ($metasDoPeriodo->isEmpty()) {
            $linha = $this->montarLinha(null, 'Todas as alas', null, $visitas);

            return [$linha];
        }

        $linhas = [];
        $metaDoHospital = $metasDoPeriodo->first(fn ($meta) => $meta->ala_unidade_id === null);

        if ($metaDoHospital !== null) {
            $linhaDoHospital = $this->montarLinha(null, 'Todas as alas', (int) $metaDoHospital->quantidade, $visitas);
            $linhas[] = $linhaDoHospital;
        }

        $metasPorAla = $metasDoPeriodo
            ->filter(fn ($meta) => $meta->ala_unidade_id !== null)
            ->keyBy(fn ($meta) => (int) $meta->ala_unidade_id);

        if ($metasPorAla->isEmpty()) {
            return $linhas;
        }

        $alaIdsDasVisitas = $visitas
            ->whereNotNull('ala_unidade_id')
            ->map(fn (Visita $visita) => (int) $visita->ala_unidade_id);
        $alaIds = $metasPorAla->keys()->merge($alaIdsDasVisitas)->unique();

        $linhasDasAlas = $alaIds
            ->map(function (int $alaId) use ($hospital, $metasPorAla, $visitas) {
                $metaDaAla = $metasPorAla->get($alaId);
                $meta = $metaDaAla !== null ? (int) $metaDaAla->quantidade : null;
                $nomeAla = $hospital->alas->firstWhere('id', $alaId)?->nome ?? 'Ala não encontrada';
                $visitasDaAla = $visitas->where('ala_unidade_id', $alaId);

                return $this->montarLinha($alaId, $nomeAla, $meta, $visitasDaAla);
            })
            ->sortBy('ala')
            ->values()
            ->all();

        $linhas = [...$linhas, ...$linhasDasAlas];
        $visitasSemAla = $visitas->whereNull('ala_unidade_id');

        if ($visitasSemAla->isNotEmpty()) {
            $linhaSemAla = $this->montarLinha(null, 'Sem ala', null, $visitasSemAla);
            $linhas[] = $linhaSemAla;
        }

        return $linhas;
    }

    /**
     * @return array<string, mixed>
     */
    private function montarLinha(?int $alaId, string $ala, ?int $meta, Collection $visitas): array
    {
        $planejadas = $visitas->count();
        $saldo = $meta !== null ? $planejadas - $meta : null;
        $situacao = $this->situacao($meta, $planejadas);
        $visitaIds = $visitas
            ->map(fn (Visita $visita) => (int) $visita->id)
            ->values()
            ->all();

        return [
            'ala_id'     => $alaId,
            'ala'        => $ala,
            'meta'       => $meta,
            'planejadas' => $planejadas,
            'saldo'      => $saldo,
            'situacao'   => $situacao,
            'visita_ids' => $visitaIds,
        ];
    }

    private function situacao(?int $meta, int $planejadas): ?string
    {
        if ($meta === null) {
            return null;
        }

        if ($planejadas === 0 && $meta > 0) {
            return 'sem_cobertura';
        }

        if ($planejadas < $meta) {
            return 'parcial';
        }

        if ($planejadas === $meta) {
            return 'completa';
        }

        return 'acima_meta';
    }
}
