<?php

namespace App\Services\Hospital\Meta;

// QUERIES
use App\Queries\Hospital\Meta\Queries;

// HELPERS
use App\Helpers\MetaHospital as MetaHospitalHelper;
use App\Helpers\User as UserHelper;
use App\Helpers\Visita as VisitaHelper;

// MODELS
use App\Models\Hospital;
use App\Models\MetaMensalHospital;
use App\Models\MetaPeriodoHospital;
use App\Models\MetaPadraoHospital;
use App\Models\MetaPeriodoPadraoHospital;
use App\Models\MetaSemanalHospital;
use App\Models\User;
use App\Models\Visita;

// LIBS EXTERNAS

// ELOQUENT
use Illuminate\Support\Collection;

// FACADES
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Service
{
    public const META_MENSAL_MAXIMA = 10;

    public const META_SEMANAL_MAXIMA = 5;

    public function __construct(private Queries $queries) {}

    public function index(User $user, Hospital $hospital, array $filtros): array
    {
        $this->validarAcesso($user, $hospital);

        try {
            $ano          = (int) ($filtros['ano'] ?? now()->year);
            $mes          = (int) ($filtros['mes'] ?? now()->month);

            $hospital->load('alas:id,hospital_id,nome');
            $hospitais = collect([$hospital]);

            $metasMensais = $this->buscarMetasMensais($hospitais, $ano, $mes);

            if (! $metasMensais['sucesso']) {
                return $metasMensais;
            }

            $contexto = $this->montarContextoIndex($hospitais, $ano, $mes, $metasMensais['dados']);

            $dadosHospitais = $hospitais
                ->map(fn (Hospital $hospital) => $this->montarHospitalIndex($hospital, $contexto))
                ->values()
                ->all();

            return $this->respostaIndex($ano, $mes, $dadosHospitais);
        } catch (\Throwable $th) {
            $this->logarErro($filtros, 'listar', formatarMensagemErro($th));

            return [
                'sucesso' => false,
                'dados'   => [],
                'erros'   => [formatarMensagemErro($th)],
            ];
        }
    }

    public function update(User $user, Hospital $hospital, array $dados): array
    {
        $this->validarAcesso($user, $hospital);

        try {
            $ano = (int) $dados['ano'];
            $mes = (int) $dados['mes'];
            $hospitaisPayload = [[
                ...$dados,
                'hospital_id' => $hospital->id,
            ]];

            $erros = $this->validarPayloadUpdate($hospitaisPayload, (int) $hospital->cidade_id, $ano, $mes);

            if ($erros !== []) {
                session()->flash('mensagem_erro', $erros[0]);

                return [
                    'sucesso' => false,
                    'dados'   => [],
                    'erros'   => $erros,
                ];
            }

            DB::beginTransaction();

            foreach ($hospitaisPayload as $hospitalPayload) {
                $falha = $this->salvarMetasDoHospital($hospitalPayload, $ano, $mes);

                if ($falha !== null) {
                    DB::rollBack();

                    return $falha;
                }

                if ((bool) ($hospitalPayload['salvar_como_padrao'] ?? false)) {
                    if ($this->metaMensalDoPayload($hospitalPayload) === null) {
                        session()->flash('mensagem_alerta', 'A meta mensal não foi informada. O padrão existente foi mantido.');
                    } else {
                        $this->salvarMetaPadrao($hospitalPayload);
                    }
                }
            }

            DB::commit();

            session()->flash('mensagem_sucesso', 'Metas salvas com sucesso!');

            return [
                'sucesso' => true,
                'dados'   => [],
                'erros'   => [],
            ];
        } catch (\Throwable $th) {
            DB::rollBack();

            $this->logarErro($dados, 'salvar', formatarMensagemErro($th));

            session()->flash('mensagem_erro', 'Erro ao salvar metas!');

            return [
                'sucesso' => false,
                'dados'   => [],
                'erros'   => [formatarMensagemErro($th)],
            ];
        }
    }

    private function validarAcesso(User $user, Hospital $hospital): void
    {
        if (! UserHelper::ehGestor($user)) {
            abort(403);
        }

        if (! UserHelper::possuiEscopoGlobal($user)
            && (int) $user->voluntario->cidade_base_id !== (int) $hospital->cidade_id) {
            abort(403);
        }

        if (! $hospital->ativo) {
            abort(403);
        }
    }

    /**
     * @return array{sucesso: bool, dados: array<int, array<string, mixed>>, erros: array<int, string>}|null
     */
    private function salvarMetasDoHospital(array $hospitalPayload, int $ano, int $mes): ?array
    {
        $hospitalId = (int) $hospitalPayload['hospital_id'];
        $metaMensal = $this->metaMensalDoPayload($hospitalPayload);

        $this->limparMetasDoHospital($hospitalId, $ano, $mes);

        if ($metaMensal === null) {
            return null;
        }

        $retornoStore = $this->queries->store([
            'hospital_id' => $hospitalId,
            'ano'         => $ano,
            'mes'         => $mes,
            'quantidade'  => $metaMensal,
            'periodicidade' => $hospitalPayload['periodicidade'] ?? 'semanal',
        ]);

        if (! $retornoStore['sucesso']) {
            session()->flash('mensagem_erro', $retornoStore['erros'][0] ?? 'Erro ao salvar metas!');

            return [
                'sucesso' => false,
                'dados'   => [],
                'erros'   => $retornoStore['erros'],
            ];
        }

        $metasPeriodos = $this->metasPeriodosDoPayload($hospitalPayload);

        if ($metasPeriodos === []) {
            return null;
        }

        $this->persistirMetasPeriodos(
            $hospitalId,
            $ano,
            $mes,
            $metasPeriodos,
            (bool) $hospitalPayload['metas_por_ala'],
            $hospitalPayload['periodicidade'] ?? 'semanal',
        );

        return null;
    }

    private function limparMetasDoHospital(int $hospitalId, int $ano, int $mes): void
    {
        MetaSemanalHospital::query()
            ->where('hospital_id', $hospitalId)
            ->where('ano', $ano)
            ->where('mes', $mes)
            ->delete();

        MetaPeriodoHospital::query()
            ->where('hospital_id', $hospitalId)
            ->where('ano', $ano)
            ->where('mes', $mes)
            ->delete();

        MetaMensalHospital::query()
            ->where('hospital_id', $hospitalId)
            ->where('ano', $ano)
            ->where('mes', $mes)
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $hospitalPayload
     */
    private function salvarMetaPadrao(array $hospitalPayload): void
    {
        $metaPadrao = MetaPadraoHospital::query()->updateOrCreate(
            ['hospital_id' => (int) $hospitalPayload['hospital_id']],
            [
                'quantidade' => (int) $hospitalPayload['meta_mensal'],
                'periodicidade' => $hospitalPayload['periodicidade'] ?? 'semanal',
                'metas_por_ala' => (bool) $hospitalPayload['metas_por_ala'],
            ],
        );

        $metaPadrao->periodos()->delete();

        foreach ($this->metasPeriodosDoPayload($hospitalPayload) as $metaPeriodo) {
            MetaPeriodoPadraoHospital::query()->create([
                'meta_padrao_hospital_id' => $metaPadrao->id,
                'ala_unidade_id' => $hospitalPayload['metas_por_ala']
                    ? ($metaPeriodo['ala_unidade_id'] ?? null)
                    : null,
                'periodo' => (int) $metaPeriodo['periodo'],
                'quantidade' => (int) $metaPeriodo['quantidade'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $metasPeriodos
     */
    private function persistirMetasPeriodos(
        int $hospitalId,
        int $ano,
        int $mes,
        array $metasPeriodos,
        bool $metasPorAla,
        string $periodicidade,
    ): void {
        foreach ($metasPeriodos as $metaPeriodo) {
            if ($periodicidade === 'semanal') {
                MetaSemanalHospital::create([
                    'hospital_id'    => $hospitalId,
                    'ala_unidade_id' => $metasPorAla ? ($metaPeriodo['ala_unidade_id'] ?? null) : null,
                    'ano'            => $ano,
                    'mes'            => $mes,
                    'semana'         => (int) $metaPeriodo['periodo'],
                    'quantidade'     => (int) $metaPeriodo['quantidade'],
                ]);
            }

            MetaPeriodoHospital::create([
                'hospital_id' => $hospitalId,
                'ala_unidade_id' => $metasPorAla ? ($metaPeriodo['ala_unidade_id'] ?? null) : null,
                'ano' => $ano,
                'mes' => $mes,
                'periodo' => (int) $metaPeriodo['periodo'],
                'quantidade' => (int) $metaPeriodo['quantidade'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $hospitaisPayload
     * @return array<int, string>
     */
    private function validarPayloadUpdate(array $hospitaisPayload, int $cidadeBaseId, int $ano, int $mes): array
    {
        $erros = [];

        $hospitalIds = array_values(array_unique(array_map(
            fn (array $payload) => (int) $payload['hospital_id'],
            $hospitaisPayload,
        )));

        $hospitais = Hospital::query()
            ->whereIn('id', $hospitalIds)
            ->where('cidade_id', $cidadeBaseId)
            ->where('ativo', true)
            ->with(['alas:id,hospital_id,nome'])
            ->get()
            ->keyBy('id');

        foreach ($hospitaisPayload as $indice => $hospitalPayload) {
            $erros = array_merge(
                $erros,
                $this->validarHospitalPayload($hospitalPayload, $indice, $hospitais, $ano, $mes),
            );
        }

        return $erros;
    }

    /**
     * @param  array<string, mixed>  $hospitalPayload
     * @return array<int, string>
     */
    private function validarHospitalPayload(
        array $hospitalPayload,
        int $indice,
        Collection $hospitais,
        int $ano,
        int $mes,
    ): array {
        $hospitalId = (int) $hospitalPayload['hospital_id'];
        $prefixo    = "hospitais.{$indice}";

        $hospital = $hospitais->get($hospitalId);

        if (! $hospital) {
            return ["{$prefixo}: hospital não pertence à sua cidade-base ou está inativo."];
        }

        $metaMensal    = $this->metaMensalDoPayload($hospitalPayload);
        $metasPeriodos = $this->metasPeriodosDoPayload($hospitalPayload);
        $metasPorAla   = (bool) ($hospitalPayload['metas_por_ala'] ?? false);
        $periodicidade = $hospitalPayload['periodicidade'] ?? 'semanal';

        if ($periodicidade === 'mensal' && ($metasPorAla || $metasPeriodos !== [] || ! empty($hospitalPayload['metas_semanais']))) {
            return ["{$prefixo}: a meta mensal não permite distribuição por período ou ala."];
        }

        if ($metaMensal === null && $metasPeriodos !== []) {
            return ["{$prefixo}: metas por período exigem meta mensal preenchida."];
        }

        if ($metasPeriodos === []) {
            return [];
        }

        return $this->validarMetasPeriodosDoHospital(
            $hospital,
            $metasPeriodos,
            $metaMensal,
            $metasPorAla,
            $prefixo,
            $ano,
            $mes,
            $periodicidade,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $metasPeriodos
     * @return array<int, string>
     */
    private function validarMetasPeriodosDoHospital(
        Hospital $hospital,
        array $metasPeriodos,
        ?int $metaMensal,
        bool $metasPorAla,
        string $prefixo,
        int $ano,
        int $mes,
        string $periodicidade,
    ): array {
        $erros          = [];
        $somaPeriodos    = 0;
        $chavesPeriodos = [];
        $periodosValidos = collect(MetaHospitalHelper::periodosDoMes($ano, $mes, $periodicidade))
            ->pluck('periodo')
            ->all();

        foreach ($metasPeriodos as $metaPeriodo) {
            $periodo = (int) $metaPeriodo['periodo'];

            if (! in_array($periodo, $periodosValidos, true)) {
                return ["{$prefixo}: período {$periodo} inválido para o mês informado."];
            }

            $alaUnidadeId = $metaPeriodo['ala_unidade_id'] ?? null;
            $chavePeriodo = $metasPorAla
                ? "{$periodo}-{$alaUnidadeId}"
                : (string) $periodo;

            if (isset($chavesPeriodos[$chavePeriodo])) {
                return ["{$prefixo}: meta de período duplicada."];
            }

            $chavesPeriodos[$chavePeriodo] = true;
            $somaPeriodos                  += (int) $metaPeriodo['quantidade'];

            $erros = array_merge(
                $erros,
                $this->validarAlaDaMetaSemanal($hospital, $metasPorAla, $alaUnidadeId, $prefixo),
            );
        }

        if ($metaMensal !== null && $somaPeriodos !== $metaMensal) {
            $erros[] = "{$prefixo}: soma das metas de período ({$somaPeriodos}) difere da meta mensal ({$metaMensal}).";
        }

        return $erros;
    }

    /**
     * @return array<int, string>
     */
    private function validarAlaDaMetaSemanal(
        Hospital $hospital,
        bool $metasPorAla,
        mixed $alaUnidadeId,
        string $prefixo,
    ): array {
        if ($metasPorAla) {
            if ($alaUnidadeId === null) {
                return ["{$prefixo}: meta semanal por ala exige ala_unidade_id."];
            }

            if (! $hospital->alas->contains('id', (int) $alaUnidadeId)) {
                return ["{$prefixo}: ala {$alaUnidadeId} não pertence ao hospital."];
            }

            return [];
        }

        if ($alaUnidadeId !== null) {
            return ["{$prefixo}: meta semanal por hospital não pode informar ala."];
        }

        return [];
    }

    /**
     * @param  Collection<int, Hospital>  $hospitais
     * @return array{sucesso: bool, dados: mixed, erros: array<int, string>}
     */
    private function buscarMetasMensais(Collection $hospitais, int $ano, int $mes): array
    {
        return $this->queries->index([
            'retornar_lista' => true,
            'hospital_ids'   => $hospitais->pluck('id')->all(),
            'ano'            => $ano,
            'mes'            => $mes,
        ]);
    }

    /**
     * @param  Collection<int, Hospital>  $hospitais
     * @param  Collection<int, MetaMensalHospital>  $metasMensais
     * @return array{
     *     ano: int,
     *     mes: int,
     *     semanas: array<int, int>,
     *     metas_mensais: Collection<int|string, MetaMensalHospital>,
     *     metas_padrao: Collection<int|string, MetaPadraoHospital>,
     *     metas_semanais: Collection<int|string, Collection<int, MetaSemanalHospital>>,
     *     realizadas: Collection<int, object>
     * }
     */
    private function montarContextoIndex(Collection $hospitais, int $ano, int $mes, Collection $metasMensais): array
    {
        $hospitalIds = $hospitais->pluck('id')->all();

        $metasSemanais = MetaPeriodoHospital::query()
            ->whereIn('hospital_id', $hospitalIds)
            ->where('ano', $ano)
            ->where('mes', $mes)
            ->get()
            ->map(function (MetaPeriodoHospital $meta) {
                $meta->semana = $meta->periodo;

                return $meta;
            });
        $hospitalIdsLegados = array_values(array_diff(
            $hospitalIds,
            $metasSemanais->pluck('hospital_id')->all(),
        ));

        if ($hospitalIdsLegados !== []) {
            $metasSemanais = $metasSemanais->concat(MetaSemanalHospital::query()
                ->whereIn('hospital_id', $hospitalIdsLegados)
                ->where('ano', $ano)
                ->where('mes', $mes)
                ->get());
        }

        $hospitalIdsSemMetaMensal = array_values(array_diff(
            $hospitalIds,
            $metasMensais->pluck('hospital_id')->all(),
        ));
        $metasPadrao = $hospitalIdsSemMetaMensal === []
            ? collect()
            : MetaPadraoHospital::query()
                ->with('periodos')
                ->whereIn('hospital_id', $hospitalIdsSemMetaMensal)
                ->get()
                ->keyBy('hospital_id');

        return [
            'ano'            => $ano,
            'mes'            => $mes,
            'semanas'        => MetaHospitalHelper::numerosSemanasDoMes($ano, $mes),
            'metas_mensais'  => $metasMensais->keyBy('hospital_id'),
            'metas_padrao'   => $metasPadrao,
            'metas_semanais' => $metasSemanais->groupBy('hospital_id'),
            'realizadas'     => $this->buscarRealizadasAgregadas($hospitalIds, $ano, $mes),
        ];
    }

    /**
     * @param  array{
     *     ano: int,
     *     mes: int,
     *     semanas: array<int, int>,
     *     metas_mensais: Collection<int|string, MetaMensalHospital>,
     *     metas_padrao: Collection<int|string, MetaPadraoHospital>,
     *     metas_semanais: Collection<int|string, Collection<int, MetaSemanalHospital>>,
     *     realizadas: Collection<int, object>
     * }  $contexto
     * @return array<string, mixed>
     */
    private function montarHospitalIndex(Hospital $hospital, array $contexto): array
    {
        $metasSemanaisHospital = $contexto['metas_semanais']->get($hospital->id, collect());
        $metaMensal            = $contexto['metas_mensais']->get($hospital->id);
        $metaPadrao            = $metaMensal ? null : $contexto['metas_padrao']->get($hospital->id);

        if ($metaPadrao) {
            $metasSemanaisHospital = $metaPadrao->periodos->map(function ($periodo) {
                $periodo->semana = $periodo->periodo;

                return $periodo;
            });
        }

        $metasPorAla           = $metaMensal ? $this->usaMetasPorAla($metasSemanaisHospital) : (bool) $metaPadrao?->metas_por_ala;
        $periodicidade         = $metaMensal?->periodicidade ?? $metaPadrao?->periodicidade ?? 'semanal';
        $periodos              = MetaHospitalHelper::periodosDoMes(
            $contexto['ano'],
            $contexto['mes'],
            $periodicidade,
        );

        return [
            'id'                => (int) $hospital->id,
            'nome'              => $hospital->nome,
            'alas'              => $this->formatarAlas($hospital),
            'meta_mensal'       => $metaMensal ? (int) $metaMensal->quantidade : ($metaPadrao ? (int) $metaPadrao->quantidade : null),
            'realizadas_mensal' => $this->realizadasMensais(
                $contexto['realizadas'],
                (int) $hospital->id,
                $metasPorAla,
            ),
            'periodicidade' => $periodicidade,
            'metas_por_ala'  => $periodicidade === 'mensal' ? false : $metasPorAla,
            'metas_semanais' => $periodicidade === 'mensal' ? [] : $this->montarMetasSemanais(
                $hospital,
                $metasSemanaisHospital,
                $contexto['realizadas'],
                $metasPorAla,
                $periodos,
            ),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $hospitais
     * @return array{sucesso: true, dados: array{ano: int, mes: int, hospitais: array<int, array<string, mixed>>}, erros: array<int, string>}
     */
    private function respostaIndex(int $ano, int $mes, array $hospitais): array
    {
        return [
            'sucesso' => true,
            'dados'   => [
                'ano'       => $ano,
                'mes'       => $mes,
                'semanas'   => MetaHospitalHelper::semanasDoMes($ano, $mes),
                'hospitais' => $hospitais,
            ],
            'erros' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $hospitalPayload
     */
    private function metaMensalDoPayload(array $hospitalPayload): ?int
    {
        if (! array_key_exists('meta_mensal', $hospitalPayload) || $hospitalPayload['meta_mensal'] === null) {
            return null;
        }

        return (int) $hospitalPayload['meta_mensal'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function metasPeriodosDoPayload(array $hospitalPayload): array
    {
        if (isset($hospitalPayload['metas_periodos'])) {
            return $hospitalPayload['metas_periodos'];
        }

        return collect($hospitalPayload['metas_semanais'] ?? [])
            ->map(fn (array $meta) => [
                ...$meta,
                'periodo' => $meta['semana'],
            ])
            ->all();
    }

    /**
     * @param  Collection<int, MetaSemanalHospital>  $metasSemanaisHospital
     */
    private function usaMetasPorAla(Collection $metasSemanaisHospital): bool
    {
        return $metasSemanaisHospital->contains(fn ($meta) => $meta->ala_unidade_id !== null);
    }

    /**
     * @return array<int, array{id: int, nome: string}>
     */
    private function formatarAlas(Hospital $hospital): array
    {
        return $hospital->alas
            ->map(fn ($ala) => [
                'id'   => (int) $ala->id,
                'nome' => $ala->nome,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int|string>  $hospitalIds
     */
    private function buscarRealizadasAgregadas(array $hospitalIds, int $ano, int $mes): Collection
    {
        $expressaoDia = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%d', inicio_em) AS INTEGER)"
            : 'DAY(inicio_em)';
        return Visita::query()
            ->select([
                'hospital_id',
                'ala_unidade_id',
                DB::raw("{$expressaoDia} as dia"),
                DB::raw('COUNT(*) as total'),
            ])
            ->whereIn('hospital_id', $hospitalIds)
            ->whereYear('inicio_em', $ano)
            ->whereMonth('inicio_em', $mes)
            ->whereIn('status', VisitaHelper::statusRealizadasValores())
            ->groupBy('hospital_id', 'ala_unidade_id')
            ->groupByRaw($expressaoDia)
            ->get();
    }

    private function realizadasMensais(Collection $realizadas, int $hospitalId, bool $metasPorAla): int
    {
        $registros = $realizadas->where('hospital_id', $hospitalId);

        if ($metasPorAla) {
            return (int) $registros
                ->whereNull('ala_unidade_id')
                ->sum('total');
        }

        return (int) $registros->sum('total');
    }

    /**
     * @param  Collection<int, MetaSemanalHospital>  $metasSemanaisHospital
     * @param  array<int, array{periodo: int, dia_inicio: int, dia_fim: int, titulo: string, sigla: string}>  $periodos
     * @return array<int, array<string, int|null>>
     */
    private function montarMetasSemanais(
        Hospital $hospital,
        Collection $metasSemanaisHospital,
        Collection $realizadas,
        bool $metasPorAla,
        array $periodos,
    ): array {
        if ($metasPorAla) {
            return $this->montarMetasSemanaisPorAla(
                $hospital,
                $metasSemanaisHospital,
                $realizadas,
                $periodos,
            );
        }

        return $this->montarMetasSemanaisPorHospital(
            $hospital,
            $metasSemanaisHospital,
            $realizadas,
            $periodos,
        );
    }

    /**
     * @param  Collection<int, MetaSemanalHospital>  $metasSemanaisHospital
     * @param  array<int, array{periodo: int, dia_inicio: int, dia_fim: int, titulo: string, sigla: string}>  $periodos
     * @return array<int, array<string, int|null>>
     */
    private function montarMetasSemanaisPorAla(
        Hospital $hospital,
        Collection $metasSemanaisHospital,
        Collection $realizadas,
        array $periodos,
    ): array {
        $resultado = [];

        foreach ($hospital->alas as $ala) {
            foreach ($periodos as $periodo) {
                $numeroPeriodo = (int) $periodo['periodo'];

                $resultado[] = [
                    'semana'         => $numeroPeriodo,
                    'ala_unidade_id' => (int) $ala->id,
                    'meta'           => $this->quantidadeMetaSemanal($metasSemanaisHospital, $numeroPeriodo, (int) $ala->id),
                    'realizadas'     => $this->realizadasNoPeriodo($realizadas, (int) $hospital->id, $periodo, (int) $ala->id),
                ];
            }
        }

        return $resultado;
    }

    /**
     * @param  Collection<int, MetaSemanalHospital>  $metasSemanaisHospital
     * @param  array<int, array{periodo: int, dia_inicio: int, dia_fim: int, titulo: string, sigla: string}>  $periodos
     * @return array<int, array<string, int|null>>
     */
    private function montarMetasSemanaisPorHospital(
        Hospital $hospital,
        Collection $metasSemanaisHospital,
        Collection $realizadas,
        array $periodos,
    ): array {
        return collect($periodos)
            ->map(fn (array $periodo) => [
                'semana'     => (int) $periodo['periodo'],
                'meta'       => $this->quantidadeMetaSemanal($metasSemanaisHospital, (int) $periodo['periodo']),
                'realizadas' => $this->realizadasNoPeriodo($realizadas, (int) $hospital->id, $periodo),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, MetaSemanalHospital>  $metasSemanaisHospital
     */
    private function quantidadeMetaSemanal(Collection $metasSemanaisHospital, int $semana, ?int $alaId = null): ?int
    {
        $meta = $metasSemanaisHospital->first(function ($item) use ($semana, $alaId) {
            if ((int) $item->semana !== $semana) {
                return false;
            }

            if ($alaId === null) {
                return $item->ala_unidade_id === null;
            }

            return (int) $item->ala_unidade_id === $alaId;
        });

        return $meta ? (int) $meta->quantidade : null;
    }

    private function realizadasNoPeriodo(
        Collection $realizadas,
        int $hospitalId,
        array $periodo,
        ?int $alaId = null,
    ): int {
        $query = $realizadas
            ->where('hospital_id', $hospitalId)
            ->filter(fn ($registro) => (int) $registro->dia >= $periodo['dia_inicio']
                && (int) $registro->dia <= $periodo['dia_fim']);

        if ($alaId !== null) {
            $query = $query->where('ala_unidade_id', $alaId);
        }

        return (int) $query->sum('total');
    }

    private function logarErro(array $dados, string $acao, string $mensagemErro): void
    {
        $mensagem = "Erro ao {$acao} metas hospitalares!";

        Log::error($mensagem, [
            'sucesso' => false,
            'dados'   => $dados,
            'erros'   => ["{$mensagem}: {$mensagemErro}"],
        ]);
    }
}
