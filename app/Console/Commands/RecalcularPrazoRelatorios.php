<?php

namespace App\Console\Commands;

use App\Enums\TipoAjusteContabilizacao;
use App\Models\VisitaRelatorio;
use App\Services\Visita\Relatorio\Prazo\Service as PrazoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RecalcularPrazoRelatorios extends Command
{
    protected $signature = 'relatorios:recalcular-prazo {--dry-run : Apenas lista os relatórios afetados, sem alterar}';
    protected $description = 'Corrige relatórios marcados fora do prazo pela regra de 48h que estão no prazo pela regra de dois dias corridos';

    public function handle(PrazoService $prazoService): int
    {
        $simulacao = (bool) $this->option('dry-run');

        $afetados = VisitaRelatorio::query()
            ->with('visita:id,fim_em,created_at')
            ->where('fora_do_prazo', true)
            ->whereDoesntHave('ajustesContabilizacao', fn ($query) => $query->where('tipo', TipoAjusteContabilizacao::AceiteRelatorioForaPrazo->value))
            ->orderBy('id')
            ->get(['id', 'visita_id', 'autor_id', 'enviado_em', 'fora_do_prazo'])
            ->filter(fn (VisitaRelatorio $relatorio) => $relatorio->visita && ! $prazoService->foraDoPrazo($relatorio->visita, $relatorio->enviado_em));

        $linhas = $afetados->map(fn (VisitaRelatorio $relatorio) => [
            'relatorio_id' => $relatorio->id,
            'visita_id'    => $relatorio->visita_id,
            'autor_id'     => $relatorio->autor_id,
            'enviado_em'   => $relatorio->enviado_em->toDateTimeString(),
            'prazo_em'     => $prazoService->prazoEm($relatorio->visita->fim_em, $relatorio->visita->created_at)->toDateTimeString(),
        ])->values();

        $this->table(['Relatório', 'Visita', 'Autor', 'Enviado em', 'Novo prazo'], $linhas->all());

        if ($simulacao) {
            $this->info("{$linhas->count()} relatório(s) seriam corrigidos. Nenhuma alteração feita (--dry-run).");

            return self::SUCCESS;
        }

        foreach ($linhas as $linha) {
            VisitaRelatorio::query()->whereKey($linha['relatorio_id'])->where('fora_do_prazo', true)->toBase()->update(['fora_do_prazo' => false]);

            Log::info('Prazo de relatório recalculado para regra de dois dias corridos.', [
                ...$linha,
                'fora_do_prazo_anterior'  => true,
                'fora_do_prazo_posterior' => false,
            ]);
        }

        $this->info("{$linhas->count()} relatório(s) corrigido(s).");

        return self::SUCCESS;
    }
}
