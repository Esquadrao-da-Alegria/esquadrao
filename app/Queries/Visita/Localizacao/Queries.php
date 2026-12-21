<?php

namespace App\Queries\Visita\Localizacao;

use App\Models\VisitaCorrecaoLocalizacao;
use Illuminate\Database\Eloquent\Collection;

class Queries
{
    public function index(int $visitaId): array
    {
        try {
            $dados = VisitaCorrecaoLocalizacao::query()
                ->with('administrador:id,name')
                ->where('visita_id', $visitaId)
                ->latest()
                ->latest('id')
                ->get();

            return [
                'sucesso' => true,
                'dados'   => $dados,
                'erros'   => [],
            ];
        } catch (\Throwable $th) {
            return [
                'sucesso' => false,
                'dados'   => new Collection(),
                'erros'   => [formatarMensagemErro($th)],
            ];
        }
    }

    public function store(array $dados): array
    {
        try {
            $model = VisitaCorrecaoLocalizacao::query()->create($dados);

            return [
                'sucesso' => true,
                'dados'   => ['model' => $model],
                'erros'   => [],
            ];
        } catch (\Throwable $th) {
            return [
                'sucesso' => false,
                'dados'   => [],
                'erros'   => [formatarMensagemErro($th)],
            ];
        }
    }
}
