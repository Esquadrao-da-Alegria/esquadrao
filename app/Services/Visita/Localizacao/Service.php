<?php

namespace App\Services\Visita\Localizacao;

use App\Enums\VisitaStatus;
use App\Models\Ala;
use App\Models\Hospital;
use App\Models\User;
use App\Models\Visita;
use App\Models\VisitaRelatorio;
use App\Queries\Visita\Localizacao\Queries;
use App\Queries\Visita\Queries as VisitaQueries;
use App\Queries\Visita\Relatorio\Queries as RelatorioQueries;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Service
{
    private const STATUS_PERMITIDOS = [
        VisitaStatus::PendenteRelatorio,
        VisitaStatus::Realizada,
        VisitaStatus::Contabilizada,
        VisitaStatus::NaoContabilizada,
    ];

    public function __construct(
        private Queries $queries,
        private VisitaQueries $visitaQueries,
        private RelatorioQueries $relatorioQueries,
    ) {}

    public function permiteCorrecao(Visita $visita): bool
    {
        return in_array($visita->status, self::STATUS_PERMITIDOS, true);
    }

    public function index(Visita $visita): array
    {
        $retornoCorrecoes = $this->queries->index($visita->id);
        $retornoRelatorios = $this->relatorioQueries->index($visita->id);
        $erros = [...$retornoCorrecoes['erros'], ...$retornoRelatorios['erros']];

        if ($erros !== []) {
            $this->logarErro($visita->id, 'listar', $erros[0]);
        }

        $relatorios = $retornoRelatorios['dados']->map(fn (VisitaRelatorio $relatorio) => [
            'id'                 => $relatorio->id,
            'autor'              => $relatorio->autor?->name,
            'enviado_em'         => $relatorio->enviado_em,
            'unidades_visitadas' => $relatorio->unidades_visitadas,
            'ala'                => $relatorio->alaUnidade,
        ]);

        return [
            'sucesso' => $erros === [],
            'dados'   => [
                'correcoes'  => $retornoCorrecoes['dados'],
                'relatorios' => $relatorios,
            ],
            'erros'   => $erros,
        ];
    }

    public function store(Visita $visita, User $administrador, array $dados): array
    {
        try {
            return DB::transaction(function () use ($visita, $administrador, $dados) {
                $visitaAtual = Visita::query()->lockForUpdate()->findOrFail($visita->id);

                return $this->corrigir($visitaAtual, $administrador, $dados);
            });
        } catch (\Throwable $th) {
            $this->logarErro($visita->id, 'corrigir', formatarMensagemErro($th));

            return $this->erroEnvelope('Não foi possível corrigir a localização. Nenhuma alteração foi salva.');
        }
    }

    private function corrigir(Visita $visita, User $administrador, array $dados): array
    {
        if (! $this->permiteCorrecao($visita)) {
            return $this->erroEnvelope('A localização só pode ser corrigida em visitas pendentes de relatório, realizadas, contabilizadas ou não contabilizadas.');
        }

        $hospitalId = (int) $dados['hospital_id'];
        $alaId = isset($dados['ala_unidade_id']) ? (int) $dados['ala_unidade_id'] : null;
        $relatorios = $this->buscarRelatoriosIncompativeis($visita->id, $hospitalId);
        $revisoes = collect($dados['relatorios'] ?? [])->keyBy('id');
        $idsIncompativeis = $relatorios->pluck('id')->sort()->values()->all();
        $idsRevisados = $revisoes->keys()->sort()->values()->all();

        if ($idsIncompativeis !== $idsRevisados) {
            return $this->erroEnvelope('Revise a ala de todos os relatórios vinculados ao hospital anterior e tente novamente.');
        }

        $localizacaoIgual = $hospitalId === $visita->hospital_id && $alaId === $visita->ala_unidade_id;

        if ($localizacaoIgual && $relatorios->isEmpty()) {
            return $this->erroEnvelope('Informe um hospital ou uma ala diferente da localização atual.');
        }

        $dadosAnteriores = $this->montarLocalizacao($visita->hospital_id, $visita->ala_unidade_id, $relatorios);

        foreach ($relatorios as $relatorio) {
            $revisao = $revisoes->get($relatorio->id);
            $alaRelatorioId = isset($revisao['ala_unidade_id']) ? (int) $revisao['ala_unidade_id'] : null;
            $retornoRelatorio = $this->relatorioQueries->update($relatorio->id, ['ala_unidade_id' => $alaRelatorioId]);

            $this->garantirSucesso($retornoRelatorio);
            $relatorio->ala_unidade_id = $alaRelatorioId;
        }

        $retornoVisita = $this->visitaQueries->update($visita->id, [
            'hospital_id'    => $hospitalId,
            'ala_unidade_id' => $alaId,
        ]);

        $this->garantirSucesso($retornoVisita);

        $dadosPosteriores = $this->montarLocalizacao($hospitalId, $alaId, $relatorios);
        $retornoCorrecao = $this->queries->store([
            'visita_id'         => $visita->id,
            'administrador_id'  => $administrador->id,
            'motivo'            => $dados['motivo'],
            'dados_anteriores'  => $dadosAnteriores,
            'dados_posteriores' => $dadosPosteriores,
        ]);

        $this->garantirSucesso($retornoCorrecao);

        return $retornoCorrecao;
    }

    private function buscarRelatoriosIncompativeis(int $visitaId, int $hospitalId): Collection
    {
        return VisitaRelatorio::query()
            ->where('visita_id', $visitaId)
            ->whereHas('alaUnidade', fn ($query) => $query->where('hospital_id', '!=', $hospitalId))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function montarLocalizacao(?int $hospitalId, ?int $alaId, Collection $relatorios): array
    {
        $hospital = Hospital::query()->without('alas')->find($hospitalId, ['id', 'nome']);
        $idsAlas = $relatorios->pluck('ala_unidade_id')->push($alaId)->filter()->unique();
        $alas = Ala::query()->whereKey($idsAlas)->get(['id', 'nome'])->keyBy('id');
        $relatoriosFormatados = $relatorios->map(fn (VisitaRelatorio $relatorio) => [
            'id'  => $relatorio->id,
            'ala' => $alas->get($relatorio->ala_unidade_id)?->toArray(),
        ])->all();

        return [
            'hospital'   => $hospital?->toArray(),
            'ala'        => $alas->get($alaId)?->toArray(),
            'relatorios' => $relatoriosFormatados,
        ];
    }

    private function garantirSucesso(array $retornoDatabase): void
    {
        if (! $retornoDatabase['sucesso']) {
            throw new \RuntimeException($retornoDatabase['erros'][0] ?? 'Erro desconhecido');
        }
    }

    private function erroEnvelope(string $mensagem): array
    {
        return ['sucesso' => false, 'dados' => [], 'erros' => [$mensagem]];
    }

    private function logarErro(int $visitaId, string $acao, string $mensagemErro): void
    {
        Log::error("Erro ao {$acao} localização da visita!", [
            'sucesso' => false,
            'dados'   => ['visita_id' => $visitaId],
            'erros'   => ["Erro ao {$acao} localização da visita: {$mensagemErro}"],
        ]);
    }
}
