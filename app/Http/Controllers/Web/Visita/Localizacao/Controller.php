<?php

namespace App\Http\Controllers\Web\Visita\Localizacao;

use App\Http\Controllers\Controller as BaseController;
use App\Http\Requests\Web\Visita\Localizacao\StoreRequest;
use App\Models\Visita;
use App\Services\Visita\Localizacao\Service;
use Illuminate\Http\RedirectResponse;

class Controller extends BaseController
{
    public function store(StoreRequest $request, Visita $visita, Service $service): RedirectResponse
    {
        $administrador = $request->user();
        $dados = $request->validated();
        $retorno = $service->store($visita, $administrador, $dados);

        if (! $retorno['sucesso']) {
            return back()->withErrors(['geral' => $retorno['erros'][0] ?? 'Erro ao corrigir a localização.']);
        }

        return redirect()->route('visitas.edit', $visita)
            ->with('mensagem_sucesso', 'Localização da visita corrigida com sucesso!');
    }
}
