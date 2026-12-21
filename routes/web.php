<?php

// CONTROLLERS
use App\Http\Controllers\Web\ConviteCadastroController;
use App\Http\Controllers\Web\Dashboard\Controller as DashboardController;
use App\Http\Controllers\Web\Dashboard\Meu\Controller as MeuDashboardController;
use App\Http\Controllers\Web\Dashboard\Visita\Hospital\Controller as DashboardVisitaHospitalController;
use App\Http\Controllers\Web\Dashboard\Visita\Participante\Controller as DashboardVisitaParticipanteController;
use App\Http\Controllers\Web\Dashboard\Visita\Participante\ExportController as DashboardVisitaParticipanteExportController;
use App\Http\Controllers\Web\Dashboard\Evento\ParticipacaoSemestral\Controller as DashboardParticipacaoSemestralController;
use App\Http\Controllers\Web\Evento\Ajuste\Controller as EventoAjusteController;
use App\Http\Controllers\Web\Evento\Foto\Controller as EventoFotoController;
use App\Http\Controllers\Web\Evento\PresencaQr\Acesso\Controller as EventoPresencaQrAcessoController;
use App\Http\Controllers\Web\Evento\PresencaQr\Confirmacao\Controller as EventoPresencaQrConfirmacaoController;
use App\Http\Controllers\Web\Evento\PresencaQr\Controller as EventoPresencaQrController;
use App\Http\Controllers\Web\EventoController;
use App\Http\Controllers\Web\EventoFinalizacaoController;
use App\Http\Controllers\Web\EventoInscricaoController;
use App\Http\Controllers\Web\EventoPresencaController;
use App\Http\Controllers\Web\Hospital\Meta\Controller as HospitalMetaController;
use App\Http\Controllers\Web\HospitalController;
use App\Http\Controllers\Web\Json\CidadeController;
use App\Http\Controllers\Web\MeuEventoController;
use App\Http\Controllers\Web\CalendarioExportController;
use App\Http\Controllers\Web\MeuPerfilController;
use App\Http\Controllers\Web\OndeAtuamosController;
use App\Http\Controllers\Web\PatrocinadorController;
use App\Http\Controllers\Web\Visita\Agenda\Liberacao\Controller as VisitaAgendaLiberacaoController;
use App\Http\Controllers\Web\Visita\Ajuste\Controller as VisitaAjusteController;
use App\Http\Controllers\Web\Visita\Localizacao\Controller as VisitaLocalizacaoController;
use App\Http\Controllers\Web\Visita\Participante\VisitaParticipanteController;
use App\Http\Controllers\Web\Visita\Relatorio\VisitaRelatorioController;
use App\Http\Controllers\Web\Visita\VisitaController;
use App\Http\Controllers\Web\Voluntario\Afastamento\Controller as VoluntarioAfastamentoController;
use App\Http\Controllers\Web\VoluntarioController;

// MODELS
use App\Models\Patrocinador;

// SERVICES
use App\Services\Dashboard\Permissao\Service as DashboardPermissaoService;

// FACADES
use Illuminate\Support\Facades\Route;

// INERTIA
use Inertia\Inertia;

// REDIRECIONAMENTOS
Route::redirect('/index.html', '/', 301);

// PÁGINAS PÚBLICAS
Route::get('/', function () {
    return Inertia::render('Home', [
        'patrocinadores' => Patrocinador::where('ativo', true)
            ->orderBy('ordem_exibicao')
            ->get(),
    ]);
})->name('home');

Route::get('/onde-atuamos', [OndeAtuamosController::class, 'index'])->name('onde_atuamos.index');

Route::get('/conheça', function () {
    return Inertia::render('Conheca/Index');
})->name('conheca.index');

Route::get('/doacoes', function () {
    return Inertia::render('Doacao/Index');
})->name('doacoes.index');

Route::get('/fale-conosco', function () {
    return Inertia::render('FaleConosco/Index');
})->name('fale_conosco.index');

// CONVITES
Route::get('/convites/{token}', [ConviteCadastroController::class, 'show'])
    ->name('convites.show');

Route::post('/convites/{token}/concluir', [ConviteCadastroController::class, 'concluir'])
    ->name('convites.concluir');

Route::get('/eventos/{evento}/presencas-qr/{sessao}', [EventoPresencaQrAcessoController::class, 'show'])
    ->middleware('signed')->name('eventos.presencas-qr.acesso');

// AUTENTICADAS
Route::middleware(['auth', 'verified'])->group(function () {

    // DASHBOARD
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // DASHBOARDS GERENCIAIS
    Route::prefix('dashboards')->name('dashboards.')->group(function () {
        Route::get('meu', [MeuDashboardController::class, 'index'])
            ->middleware('can:'.DashboardPermissaoService::MEU_DASHBOARD)->name('meu');

        Route::get('visao-geral', function () {
            return Inertia::render('Dashboard/Gerencial', [
                'titulo' => 'Visão geral',
                'descricao' => 'Os indicadores gerais serão disponibilizados nesta área.',
            ]);
        })->middleware('can:'.DashboardPermissaoService::VISAO_GERAL)->name('visao-geral');

        Route::get('visitas-por-hospital', [DashboardVisitaHospitalController::class, 'index'])
            ->middleware('can:'.DashboardPermissaoService::VISITAS_POR_HOSPITAL)
            ->name('visitas-por-hospital');
        Route::get('visitas-por-hospital/{hospital}', [DashboardVisitaHospitalController::class, 'show'])
            ->middleware('can:'.DashboardPermissaoService::VISITAS_POR_HOSPITAL)
            ->name('visitas-por-hospital.show');

        Route::get('visitas-por-participante', [DashboardVisitaParticipanteController::class, 'index'])
            ->middleware('can:'.DashboardPermissaoService::VISITAS_POR_PARTICIPANTE)
            ->name('visitas-por-participante');
        Route::get('visitas-por-participante/exportar/{formato}', DashboardVisitaParticipanteExportController::class)
            ->middleware('can:'.DashboardPermissaoService::VISITAS_POR_PARTICIPANTE)
            ->name('visitas-por-participante.exportar');
        Route::get('visitas-por-participante/{voluntario}', [DashboardVisitaParticipanteController::class, 'show'])
            ->middleware('can:'.DashboardPermissaoService::VISITAS_POR_PARTICIPANTE)
            ->name('visitas-por-participante.show');

        Route::get('participacao-semestral', DashboardParticipacaoSemestralController::class)
            ->middleware('can:'.DashboardPermissaoService::PARTICIPACAO_SEMESTRAL)
            ->name('participacao-semestral');
    });

    // AJUDA
    Route::get('ajuda', function () {
        return Inertia::render('Ajuda/Index');
    })->name('ajuda.index');

    // CALENDÁRIO — EXPORTAR
    Route::prefix('calendario/exportar')->name('calendario.exportar.')->group(function () {
        Route::get('visitas', [CalendarioExportController::class, 'visitas'])->name('visitas');
        Route::get('eventos', [CalendarioExportController::class, 'eventos'])->name('eventos');
    });

    // JSON
    ROUTE::prefix('json')->name('json.')->group(function () {
        Route::get('cidades', [CidadeController::class, 'index'])->name('cidades.index');
    });

    // EVENTOS
    Route::get('/eventos', [EventoController::class, 'index'])->name('eventos.index');

    Route::middleware(['administrador'])->group(function () {
        Route::get('/eventos/create', [EventoController::class, 'create'])->name('eventos.create');
        Route::post('/eventos', [EventoController::class, 'store'])->name('eventos.store');
        Route::post('/eventos/{evento}/ajustes-participacao', [EventoAjusteController::class, 'store'])->name('eventos.ajustes-participacao.store');
    });

    Route::get('/meus-eventos', [MeuEventoController::class, 'index'])->name('meus-eventos.index');

    Route::get('/eventos/presencas-qr/confirmar', [EventoPresencaQrConfirmacaoController::class, 'show'])->name('eventos.presencas-qr.confirmacao.show');
    Route::post('/eventos/presencas-qr/confirmar', [EventoPresencaQrConfirmacaoController::class, 'store'])->name('eventos.presencas-qr.confirmacao.store');

    Route::get('/meu-perfil', [MeuPerfilController::class, 'edit'])->name('meu-perfil.edit');
    Route::patch('/meu-perfil', [MeuPerfilController::class, 'update'])->name('meu-perfil.update');
    Route::post('/meu-perfil/foto', [MeuPerfilController::class, 'updateFoto'])->name('meu-perfil.foto.update');
    Route::delete('/meu-perfil/foto', [MeuPerfilController::class, 'destroyFoto'])->name('meu-perfil.foto.destroy');

    Route::get('/eventos/{evento}', [EventoController::class, 'show'])->name('eventos.show');
    Route::post('/eventos/{evento}/foto', [EventoFotoController::class, 'store'])->name('eventos.foto.store');
    Route::delete('/eventos/{evento}/foto', [EventoFotoController::class, 'destroy'])->name('eventos.foto.destroy');
    Route::post('/eventos/{evento}/inscricao', [EventoInscricaoController::class, 'store'])->name('eventos.inscricao.store');
    Route::delete('/eventos/{evento}/inscricao', [EventoInscricaoController::class, 'destroy'])->name('eventos.inscricao.destroy');

    Route::post('/eventos/{evento}/finalizar', [EventoFinalizacaoController::class, 'store'])->name('eventos.finalizar');
    Route::put('/eventos/{evento}/presencas', [EventoPresencaController::class, 'update'])->name('eventos.presencas.update');
    Route::post('/eventos/{evento}/presencas-qr/sessoes', [EventoPresencaQrController::class, 'store'])->name('eventos.presencas-qr.sessoes.store');
    Route::delete('/eventos/{evento}/presencas-qr/sessoes/{sessao}', [EventoPresencaQrController::class, 'destroy'])->name('eventos.presencas-qr.sessoes.destroy');

    // HOSPITAIS — METAS
    Route::get('hospitais/{hospital}/metas', [HospitalMetaController::class, 'index'])->name('hospitais.metas.index');
    Route::put('hospitais/{hospital}/metas', [HospitalMetaController::class, 'update'])->name('hospitais.metas.update');

    // VISITAS — LIBERAÇÃO DE AGENDA
    Route::get('visitas/agenda-liberacao', fn () => redirect('/visitas'))->name('visitas.agenda-liberacao.index');
    Route::put('visitas/agenda-liberacao', [VisitaAgendaLiberacaoController::class, 'update'])->name('visitas.agenda-liberacao.update');

    // VISITAS
    Route::prefix('visitas')->name('visitas.')->group(function () {
        Route::get('/', [VisitaController::class, 'index'])->name('index');
        Route::get('create', [VisitaController::class, 'create'])->name('create');
        Route::post('/', [VisitaController::class, 'store'])->name('store');
        Route::get('{visita}/edit', [VisitaController::class, 'edit'])->name('edit');
        Route::put('{visita}', [VisitaController::class, 'update'])->name('update');
        Route::post('{visita}/cancelar', [VisitaController::class, 'cancelar'])->name('cancelar');

        Route::middleware('administrador')->prefix('{visita}/ajustes-contabilizacao')->name('ajustes-contabilizacao.')->group(function () {
            Route::post('/', [VisitaAjusteController::class, 'store'])->name('store');
        });

        Route::middleware('administrador')->prefix('{visita}/correcoes-localizacao')->name('correcoes-localizacao.')->group(function () {
            Route::post('/', [VisitaLocalizacaoController::class, 'store'])->name('store');
        });

        Route::prefix('{visita}/relatorios')->scopeBindings()->name('relatorios.')->group(function () {
            Route::get('/', [VisitaRelatorioController::class, 'index'])->name('index');
            Route::get('create', [VisitaRelatorioController::class, 'create'])->name('create');
            Route::post('/', [VisitaRelatorioController::class, 'store'])->name('store');
            Route::get('{relatorio}', [VisitaRelatorioController::class, 'show'])->name('show');
            Route::get('{relatorio}/edit', [VisitaRelatorioController::class, 'edit'])->name('edit');
            Route::put('{relatorio}', [VisitaRelatorioController::class, 'update'])->name('update');
            Route::get('{relatorio}/pdf', [VisitaRelatorioController::class, 'pdf'])->name('pdf');
        });

        Route::post('{visita}/participantes', [VisitaParticipanteController::class, 'store'])
            ->name('participantes.store');

        Route::delete('{visita}/participantes/{participante}', [VisitaParticipanteController::class, 'destroy'])
            ->name('participantes.destroy');
    });

    // ADMINISTRADOR
    Route::middleware(['administrador'])->group(function () {
        Route::post('/eventos', [EventoController::class, 'store'])->name('eventos.store');
        Route::get('/eventos/{evento}/edit', [EventoController::class, 'edit'])->name('eventos.edit');
        Route::put('/eventos/{evento}', [EventoController::class, 'update'])->name('eventos.update');
        Route::post('/eventos/{evento}/cancelar', [EventoController::class, 'cancelar'])->name('eventos.cancelar');
        Route::delete('/eventos/{evento}', [EventoController::class, 'destroy'])->name('eventos.destroy');

        Route::post('/voluntarios/convite', [VoluntarioController::class, 'storeConvite'])
            ->name('voluntarios.convite.store');

        Route::post('/voluntarios/{voluntario}/reenviar-convite', [VoluntarioController::class, 'reenviarConvite'])
            ->name('voluntarios.convite.reenviar');

        Route::delete('/voluntarios/{voluntario}/convite', [VoluntarioController::class, 'cancelarConvite'])
            ->name('voluntarios.convite.cancelar');

        Route::patch('/voluntarios/{voluntario}/reativar', [VoluntarioController::class, 'reativar'])
            ->name('voluntarios.reativar');

        Route::prefix('voluntarios/{voluntario}/afastamentos')->scopeBindings()->name('voluntarios.afastamentos.')->group(function () {
            Route::post('/', [VoluntarioAfastamentoController::class, 'store'])->name('store');
            Route::put('{afastamento}', [VoluntarioAfastamentoController::class, 'update'])->name('update');
            Route::delete('{afastamento}', [VoluntarioAfastamentoController::class, 'destroy'])->name('destroy');
            Route::post('{afastamento}/prorrogar', [VoluntarioAfastamentoController::class, 'prorrogar'])->name('prorrogar');
            Route::post('{afastamento}/encerrar', [VoluntarioAfastamentoController::class, 'encerrar'])->name('encerrar');
        });

        Route::resource('/voluntarios', VoluntarioController::class)
            ->parameters(['voluntarios' => 'voluntario'])
            ->except(['show']);

        Route::resource('/hospitais', HospitalController::class)->parameters(['hospitais' => 'hospital'])->except(['index']);
        Route::resource('/patrocinadores', PatrocinadorController::class)->parameters(['patrocinadores' => 'patrocinador']);
    });

    Route::get('/hospitais', [HospitalController::class, 'index'])->name('hospitais.index');
});

// ROTAS AUXILIARES
require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
