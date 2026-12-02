<?php

use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\ApiTesterController;
use App\Http\Controllers\AssignmentHistoryController;
use App\Http\Controllers\BlacklistController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\CallcenterController;
use App\Http\Controllers\CallcenterPerformanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PartnerStatsController;
use App\Http\Controllers\PhonenumberController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\RejectedCallController;
use App\Http\Controllers\AgentAlertController;
use App\Http\Controllers\CallReviewController;
use App\Http\Controllers\PilotageController;
use App\Http\Controllers\RoutingLogController;
use App\Http\Controllers\RsvaAuditController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SipServerController;
use App\Http\Controllers\SoftphoneController;
use App\Http\Controllers\SoftphoneTesterController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TelephonyController;
use App\Http\Controllers\SourcePaymentController;
use App\Http\Controllers\SuperviseurController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\BrandCheckController;
use App\Http\Controllers\BrandRequestController;
use App\Http\Controllers\BrandController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ── Routes publiques ───────────────────────────────────────────────────────────
// Documentation API (publique)
Route::get('/api-documentation/{apiKey}', [ApiDocumentationController::class, 'show']);

// Stats partenaires
Route::get('/partners/{sources}/{hash}', [PartnerStatsController::class, 'show']);
Route::prefix('partners/{sources}/{hash}/data')->group(function () {
    Route::get('/daily-breakdown', [PartnerStatsController::class, 'dailyBreakdown']);
    Route::get('/hourly-breakdown', [PartnerStatsController::class, 'hourlyBreakdown']);
    Route::get('/monthly-breakdown', [PartnerStatsController::class, 'monthlyBreakdown']);
    Route::get('/balances', [PartnerStatsController::class, 'balances']);
    Route::get('/payments', [PartnerStatsController::class, 'payments']);
    Route::get('/reconcile', [PartnerStatsController::class, 'reconcile']);
    Route::get('/filter-options', [PartnerStatsController::class, 'filterOptions']);
});

// Superviseur : page de Fred, accessible avec la session du panel ou ?key= (voir SuperviseurController)
Route::get('/superviseur', [SuperviseurController::class, 'show'])->name('superviseur');
Route::get('/superviseur/data', [SuperviseurController::class, 'data']);

// La requête suit la redirection (/?month=2026-10 ouvre octobre)
Route::get('/', fn (\Illuminate\Http\Request $r) => redirect('/dashboard'.($r->getQueryString() ? '?'.$r->getQueryString() : '')));

Route::middleware(['auth'])->group(function () {

    // ── Pages (Inertia) ───────────────────────────────────────────────────────
    // Dashboard ; Qualité audio (sortie du Dashboard).
    // /dashboard-full : l'ancienne adresse du dashboard complet
    Route::get('/dashboard', fn () => Inertia::render('Dashboard'))->name('dashboard');
    Route::get('/quality', fn () => Inertia::render('Quality'))->name('quality');
    Route::get('/dashboard-full', fn (\Illuminate\Http\Request $r) => redirect('/dashboard'.($r->getQueryString() ? '?'.$r->getQueryString() : '')));
    // Ancien tableau de bord mini : revenu par appel, attente avant décroché et part de non décrochés sont dans Jour par jour
    // (colonnes « CA par appel » et « Non décrochés et attente », ouvertes) ; mois et filtres repris
    Route::get('/dashboard-mini', function (\Illuminate\Http\Request $r) {
        $q = array_filter($r->only(['source_id', 'provider_id', 'company_id', 'brand_name', 'carrier', 'agent_name', 'platform']), fn ($v) => is_string($v) && $v !== '');
        if (preg_match('/^\d{4}-\d{2}$/', (string) $r->query('month'))) {
            $q = ['month' => $r->query('month')] + $q;
        }

        return redirect('/dashboard?'.http_build_query($q + ['with_loss' => 'true', 'with_per_call' => 'true']), 301);
    });
    Route::get('/calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('/calls/export', [CallController::class, 'export'])->name('calls.export');
    Route::get('/calls/{call}', [CallController::class, 'show'])->name('calls.show');

    // Fournisseurs : providers et companies réunis (anciennes adresses redirigées vers la page et la bonne fiche)
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::redirect('/providers', '/suppliers');
    Route::redirect('/companies', '/suppliers');
    Route::redirect('/providers/create', '/suppliers?new=provider');
    Route::redirect('/companies/create', '/suppliers?new=company');
    Route::get('/providers/{id}/edit', fn ($id) => redirect('/suppliers?provider='.(int) $id))->whereNumber('id');
    Route::get('/companies/{id}/edit', fn ($id) => redirect('/suppliers?company='.(int) $id))->whereNumber('id');

    Route::get('/sources', [SourceController::class, 'index'])->name('sources.index');
    Route::get('/sources/create', [SourceController::class, 'create'])->name('sources.create');
    Route::post('/sources', [SourceController::class, 'store'])->name('sources.store');
    Route::get('/sources/{source}/edit', [SourceController::class, 'edit'])->name('sources.edit');
    Route::put('/sources/{source}', [SourceController::class, 'update'])->name('sources.update');
    Route::get('/sources/{source}', [SourceController::class, 'show'])->whereNumber('source')->name('sources.show');

    // Numéros : le parc, avec en vues le journal des assignations, le journal de routage et l'audit RSVA.
    // Les anciennes adresses redirigent vers la vue, filtres repris (favoris et liens gardés).
    $numeros = function (array $extra, array $keep = []) {
        return function (\Illuminate\Http\Request $r) use ($extra, $keep) {
            $q = $extra;
            foreach ($keep as $from => $to) {
                if ($r->filled($from)) {
                    $q[$to] = $r->input($from);
                }
            }
            if (($r->input('status') ?? null) && in_array($r->input('status'), ['error', 'failed', 'failure', 'success'], true)) {
                $q['result'] = $r->input('status') === 'success' ? 'ok' : 'error';
            }
            if ($r->filled('start_date') && ! $r->filled('search')) {
                $q += ['period' => 'day', 'date' => $r->input('start_date')];
            }

            return redirect('/phonenumbers'.($q ? '?'.http_build_query($q) : ''));
        };
    };
    $keep = ['search' => 'q', 'company_id' => 'company_id', 'provider_id' => 'provider_id', 'source_id' => 'source_id'];
    Route::get('/phonenumbers', [PhonenumberController::class, 'index'])->name('phonenumbers.index');
    Route::get('/phonenumbers/audit-rsva', $numeros(['vue' => 'rsva'], $keep))->name('phonenumbers.rsva-audit');
    Route::get('/phonenumbers/create', $numeros(['ajouter' => 1]))->name('phonenumbers.create');
    Route::get('/phonenumbers/{id}/edit', fn (int $id) => redirect("/phonenumbers?numero={$id}"))->whereNumber('id')->name('phonenumbers.edit');

    // Live : le plateau en direct (ex « Serveur SIP », qui reprend aussi les chiffres du Superviseur)
    Route::get('/live', [SipServerController::class, 'index'])->name('live');
    Route::redirect('/sip-server', '/live');
    Route::get('/softphone/history', [SoftphoneController::class, 'history'])->name('softphone.history');
    Route::get('/sip-server/settings', [SipServerController::class, 'settings'])->name('sip-server.settings');
    // Centres : rentabilité et productivité des centres
    Route::get('/callcenters', [CallcenterController::class, 'index'])->name('callcenters.index');
    Route::get('/callcenters/report', [CallcenterController::class, 'report'])->name('callcenters.report');
    // Performance CC : l'ancienne page des centres, gardée telle quelle (habillage du kit)
    Route::get('/callcenter-performance', [CallcenterPerformanceController::class, 'index'])->name('callcenter-performance.index');
    Route::get('/callcenter-performance/report', [CallcenterPerformanceController::class, 'report'])->name('callcenter-performance.report');

    // Liste noire : inscription et modification dans la page (anciennes adresses redirigées)
    Route::get('/blacklists', [BlacklistController::class, 'index'])->name('blacklists.index');
    Route::get('/blacklists/create', [BlacklistController::class, 'create'])->name('blacklists.create');
    Route::get('/blacklists/{blacklist}/edit', [BlacklistController::class, 'edit'])->name('blacklists.edit');

    Route::get('/assignment-history', $numeros(['vue' => 'assignations'], $keep))->name('assignment-history.index');

    // Appels rejetés : bloc de la page Service. Un ancien lien avec un mois ou un filtre (source, company, provider) ouvre Service,
    // bloc Appels rejetés en vue Mois par mois, mêmes filtres, sur le mois demandé (le mois en cours à défaut) : ses jours, raison
    // par raison, comme l'ancienne page
    Route::get('/rejected-calls', function (\Illuminate\Http\Request $r) {
        $q = array_filter($r->only(['source_id', 'company_id', 'provider_id']), fn ($v) => is_string($v) && preg_match('/^\d+(,\d+)*$/', $v));
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('month')) ? $r->query('month') : null;
        if (!$q && !$month) {
            return redirect('/service', 301);
        }

        return redirect('/service?'.http_build_query(['rj' => 'mois', 'rj_month' => $month ?? \Carbon\Carbon::now('Europe/Paris')->format('Y-m')] + $q), 301);
    });
    Route::get('/calls-to-review', [CallReviewController::class, 'index'])->name('calls-to-review.index');
    Route::get('/agent-alerts', [AgentAlertController::class, 'index'])->name('agent-alerts.index');
    Route::redirect('/wait-loss', '/service', 301);
    Route::get('/service', [PilotageController::class, 'index'])->name('service.index');
    // Ancien Pilotage : hier et un jour choisi → ce jour ; 7 derniers jours → la semaine ; 4 à 26 semaines → 4 semaines
    Route::get('/pilotage', function (\Illuminate\Http\Request $r) {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('date')) ? $r->query('date') : null;
        $q = match ($r->query('period')) {
            'yesterday' => ['period' => 'day', 'date' => \Carbon\Carbon::now('Europe/Paris')->subDay()->toDateString()],
            'day' => $date ? ['period' => 'day', 'date' => $date] : [],
            'week' => ['period' => 'week'],
            'w4', 'w8', 'w12', 'w26', 'weeks' => ['period' => 'weeks'],
            default => [],
        };

        return redirect('/service'.($q ? '?'.http_build_query($q) : ''), 301);
    });
    Route::redirect('/staffing', '/service');
    Route::get('/assistant', [AssistantController::class, 'index'])->name('assistant.index');
    Route::get('/superviseur/settings', [SuperviseurController::class, 'settings'])->name('superviseur.settings');
    Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
    Route::get('/brands/create', [BrandController::class, 'create'])->name('brands.create');
    Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
    Route::get('/brands/transfer-check', [BrandCheckController::class, 'index'])->name('brands.transfer-check');
    Route::get('/brands/requests', [BrandRequestController::class, 'index'])->name('brands.requests');
    Route::get('/brands/triage', [BrandRequestController::class, 'triagePage'])->name('brands.triage');
    // Anciennes adresses : la page d'une demande ouvre son dossier dans la page unique
    Route::get('/brands/requests/{key}', [BrandRequestController::class, 'show'])->where('key', '[A-Za-z0-9]+')->name('brands.requests.show');
    Route::get('/brands/{brand}/edit', [BrandController::class, 'edit'])->name('brands.edit');
    Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');

    Route::get('/routing-logs', $numeros(['vue' => 'routage'], $keep))->name('routing-logs.index');
    Route::get('/routing-logs/{id}', [RoutingLogController::class, 'redirectShow'])->whereNumber('id')->name('routing-logs.show');

    // Testeurs : testeur de softphone et testeur d'API réunis, en deux vues (anciennes adresses redirigées)
    Route::get('/testers', [SoftphoneTesterController::class, 'index'])->name('testers.index');
    Route::get('/softphone-tester', fn () => redirect('/testers?vue=appel'))->name('softphone-tester.index');
    Route::get('/api-tester', fn (\Illuminate\Http\Request $r) => redirect('/testers?'.http_build_query(['vue' => 'api'] + ($r->filled('source_id') ? ['source_id' => $r->input('source_id')] : []))))->name('api-tester.index');

    // Soldes : réunis dans Sources (bloc Mouvements)
    Route::permanentRedirect('/soldes', '/sources#mouvements')->name('soldes.index');

    // ── Data endpoints (XHR / JSON) ───────────────────────────────────────────
    // All return JSON for Vue XHR calls. Add your routes here.
    Route::prefix('data')->group(function () {
        // Recherche globale (palette ⌘K de la barre du haut)
        Route::get('/search', [SearchController::class, 'index']);
        Route::get('/stats', [DashboardController::class, 'stats']);
        Route::get('/chart-data', [DashboardController::class, 'chartData']);
        Route::get('/brand-distribution', [DashboardController::class, 'brandDistribution']);
        Route::get('/daily-breakdown', [DashboardController::class, 'dailyBreakdown']);
        Route::get('/audio-quality', [DashboardController::class, 'audioQualityReport']);
        Route::get('/audio-quality/degraded', [DashboardController::class, 'degradedCalls']);
        Route::get('/company-breakdown', [DashboardController::class, 'companyBreakdown']);
        Route::get('/hourly-breakdown', [DashboardController::class, 'hourlyBreakdown']);
        Route::get('/dashboard/filter-options', [DashboardController::class, 'filterOptions']);
        Route::get('/overview/daily', [OverviewController::class, 'daily']);
        Route::get('/overview/brands', [OverviewController::class, 'brands']);
        Route::get('/overview/sources', [OverviewController::class, 'sources']);
        Route::get('/overview/displays-daily', [OverviewController::class, 'displaysDaily']);
        Route::get('/overview/sources/{source}/daily', [OverviewController::class, 'sourceDaily'])->whereNumber('source');
        Route::get('/calls/filter-options', [CallController::class, 'filterOptions']);
        Route::get('/calls/lookup', [CallController::class, 'lookup']);
        Route::get('/calls', [CallController::class, 'data']);
        Route::get('/calls/summary', [CallController::class, 'summary']);
        Route::get('/calls/{call}/detail', [CallController::class, 'detail'])->whereNumber('call');

        Route::get('/providers/selfhosted', [ProviderController::class, 'selfhostedList']);
        Route::get('/suppliers', [SupplierController::class, 'data']);
        Route::get('/suppliers/secret', [SupplierController::class, 'secret']);
        Route::post('/suppliers/providers', [SupplierController::class, 'storeProvider']);
        Route::put('/suppliers/providers/{provider}', [SupplierController::class, 'updateProvider']);
        Route::post('/suppliers/companies', [SupplierController::class, 'storeCompany']);
        Route::put('/suppliers/companies/{company}', [SupplierController::class, 'updateCompany']);


        Route::get('/sources', [SourceController::class, 'data']);
        Route::get('/sources/{source}', [SourceController::class, 'detail'])->whereNumber('source');
        Route::post('/sources/generate-partner-url', [SourceController::class, 'generatePartnerUrl']);
        // Répartition des numéros (poids, Provider · Company, tarif CA) : éditeur rapide de la liste et de la fiche
        Route::put('/sources/{source}/split', [SourceController::class, 'updateSplit'])->whereNumber('source');
        Route::get('/sources/{source}/recalculate', [SourcePaymentController::class, 'recalculatePreview']);
        Route::post('/sources/{source}/sync-solde', [SourcePaymentController::class, 'syncSolde']);

        Route::get('/source-payments', [SourcePaymentController::class, 'data']);
        Route::post('/source-payments', [SourcePaymentController::class, 'store']);
        Route::post('/source-payments/transfer', [SourcePaymentController::class, 'transfer']);
        Route::patch('/source-payments/{payment}', [SourcePaymentController::class, 'updateMotif'])->whereNumber('payment');

        Route::get('/phonenumbers/has-invalid-routing', [PhonenumberController::class, 'hasInvalidRouting']);
        Route::get('/phonenumbers/issues', [PhonenumberController::class, 'issues']);
        Route::get('/phonenumbers/live', [PhonenumberController::class, 'live']);
        Route::get('/phonenumbers/breakdown', [PhonenumberController::class, 'breakdown']);
        Route::get('/phonenumbers', [PhonenumberController::class, 'data']);
        Route::get('/phonenumbers/{id}/sheet', [PhonenumberController::class, 'sheet'])->whereNumber('id');
        Route::post('/phonenumbers/bulk-delete', [PhonenumberController::class, 'bulkDelete']);
        Route::post('/phonenumbers/bulk-restore', [PhonenumberController::class, 'bulkRestore']);
        Route::post('/phonenumbers/bulk-update', [PhonenumberController::class, 'bulkUpdate']);
        Route::post('/phonenumbers/bulk-import', [PhonenumberController::class, 'bulkImport']);
        Route::post('/phonenumbers/manual-route', [PhonenumberController::class, 'manualRoute']);
        Route::post('/phonenumbers/cancel-deletion', [PhonenumberController::class, 'cancelDeletion']);
        Route::post('/phonenumbers/force-delete', [PhonenumberController::class, 'forceDelete']);
        Route::get('/phonenumbers/rsva-audit/numbers', [RsvaAuditController::class, 'numbers']);
        Route::get('/phonenumbers/{phonenumber}/rsva-status', [RsvaAuditController::class, 'check'])->withTrashed();

        Route::get('/softphone/credentials', [SoftphoneController::class, 'credentials']);
        Route::get('/softphone/calls', [SoftphoneController::class, 'calls']);
        Route::get('/softphone-tester', [SoftphoneTesterController::class, 'data']);
        Route::get('/softphone-tester/calls', [SoftphoneTesterController::class, 'calls']);
        Route::post('/softphone-tester/calls/{linkedid}/hangup', [SoftphoneTesterController::class, 'hangup']);
        Route::post('/softphone/calls/{id}/browser-log', [SoftphoneController::class, 'browserLog']);
        Route::get('/softphone/calls/{id}/log/{kind}', [SoftphoneController::class, 'log']);
        Route::get('/sip/status', [SipServerController::class, 'status']);
        Route::get('/sip-settings', [SipServerController::class, 'data']);
        Route::get('/sip/sounds/{name}', [SipServerController::class, 'sound']);
        Route::post('/sip/trusted-ips', [SipServerController::class, 'addIp']);
        Route::delete('/sip/trusted-ips/{ip}', [SipServerController::class, 'deleteIp'])->where('ip', '.*');
        Route::post('/sip/sounds/chunk', [SipServerController::class, 'uploadSoundChunk']);
        Route::get('/sip/sounds/chunk/{uploadId}', [SipServerController::class, 'uploadSoundStatus']);
        Route::delete('/sip/sounds/{name}', [SipServerController::class, 'deleteSound']);
        Route::put('/sip/playlist', [SipServerController::class, 'updatePlaylist']);
        Route::put('/sip/welcome', [SipServerController::class, 'updateWelcome']);
        Route::get('/live', [SuperviseurController::class, 'live']);
        Route::get('/telephony', [TelephonyController::class, 'status']);
        Route::get('/telephony/network', [TelephonyController::class, 'network']);
        Route::get('/telephony/break-advice', [TelephonyController::class, 'breakAdvice']);
        Route::put('/telephony/settings', [TelephonyController::class, 'updateSettings']);
        Route::put('/telephony/agents/{agent}', [TelephonyController::class, 'updateAgent'])->whereNumber('agent');

        Route::get('/callcenters', [CallcenterController::class, 'data']);
        Route::get('/callcenters/agent', [CallcenterController::class, 'agent']);
        Route::get('/callcenters/csv', [CallcenterController::class, 'csv']);
        Route::get('/callcenter-performance', [CallcenterPerformanceController::class, 'data']);
        Route::get('/callcenter-performance/agent', [CallcenterPerformanceController::class, 'agentDaily']);
        Route::get('/callcenter-performance/csv', [CallcenterPerformanceController::class, 'csv']);

        Route::get('/blacklists', [BlacklistController::class, 'data']);
        Route::post('/blacklists', [BlacklistController::class, 'store']);
        Route::get('/blacklists/{blacklist}', [BlacklistController::class, 'show']);
        Route::patch('/blacklists/{blacklist}', [BlacklistController::class, 'update']);
        Route::delete('/blacklists/{blacklist}', [BlacklistController::class, 'destroy']);

        Route::get('/assignment-history/summary', [AssignmentHistoryController::class, 'summary']);
        Route::get('/assignment-history', [AssignmentHistoryController::class, 'data']);

        Route::get('/calls-to-review', [CallReviewController::class, 'data']);
        Route::get('/calls-to-review/reported-today', [CallReviewController::class, 'reportedToday']);
        Route::get('/agent-alerts', [AgentAlertController::class, 'data']);
        Route::get('/agent-alerts/agent', [AgentAlertController::class, 'agent']);
        Route::get('/calls-to-review/{id}', [CallReviewController::class, 'detail'])->whereNumber('id');
        Route::get('/service/rejected', [RejectedCallController::class, 'service']);
        Route::get('/service/rejected/calls', [RejectedCallController::class, 'serviceCalls']);
        Route::get('/service/rejected/months', [RejectedCallController::class, 'serviceMonths']);
        Route::get('/pilotage', [PilotageController::class, 'data']);
        Route::get('/pilotage/voxnode-examples', [PilotageController::class, 'voxnodeExamples']);
        // Superviseur (réglages) : fichier en ligne (téléchargement, mise en ligne en multipart, remise en ligne du fichier d'avant), clé
        Route::get('/superviseur/html', [SuperviseurController::class, 'downloadHtml']);
        Route::put('/superviseur/html', [SuperviseurController::class, 'updateHtml']);
        Route::put('/superviseur/html/previous', [SuperviseurController::class, 'restorePrevious']);
        Route::put('/superviseur/key', [SuperviseurController::class, 'updateKey']);
        Route::get('/brands', [BrandController::class, 'data']);
        Route::get('/brands/stats', [BrandController::class, 'stats']);
        Route::patch('/brands/{brand}/flags', [BrandController::class, 'flags'])->whereNumber('brand');
        // Marques demandées (une seule page, /brands/requests) : liste, palette des fiches, dossier, Traitées, actions
        Route::get('/brand-requests', [BrandRequestController::class, 'list']);
        Route::get('/brand-requests/count', [BrandRequestController::class, 'count']);
        Route::get('/brand-requests/brands', [BrandRequestController::class, 'brands']);
        Route::get('/brand-requests/dossier', [BrandRequestController::class, 'dossier']);
        Route::get('/brand-requests/handled', [BrandRequestController::class, 'handled']);
        Route::get('/brand-requests/number-transfers', [BrandRequestController::class, 'numberTransfers']);
        Route::post('/brand-requests/hold', [BrandRequestController::class, 'hold']);
        Route::post('/brand-requests/link', [BrandRequestController::class, 'link']);
        Route::post('/brand-requests/link-batch', [BrandRequestController::class, 'linkBatch']);
        Route::post('/brand-requests/create', [BrandRequestController::class, 'create']);
        Route::post('/brand-requests/ignore', [BrandRequestController::class, 'ignore']);
        Route::post('/brand-requests/undo', [BrandRequestController::class, 'undo']);
        Route::post('/brand-requests/reopen', [BrandRequestController::class, 'reopen']);
        Route::get('/brand-checks', [BrandCheckController::class, 'data']);
        Route::post('/brand-checks/measure', [BrandCheckController::class, 'measure']);
        Route::put('/brand-checks/check', [BrandCheckController::class, 'check']);
        Route::get('/assistant/conversations', [AssistantController::class, 'conversations']);
        Route::get('/assistant/conversations/{id}', [AssistantController::class, 'show'])->whereNumber('id');
        Route::post('/assistant/ask', [AssistantController::class, 'ask']);
        Route::get('/assistant/runs/{runId}', [AssistantController::class, 'run'])->whereUuid('runId');
        Route::post('/assistant/runs/{runId}/stop', [AssistantController::class, 'stop'])->whereUuid('runId');

        Route::get('/routing-logs/summary', [RoutingLogController::class, 'summary']);
        Route::get('/routing-logs/{id}', [RoutingLogController::class, 'show'])->whereNumber('id');
        Route::get('/routing-logs', [RoutingLogController::class, 'data']);

        Route::get('/api-tester/sources', [ApiTesterController::class, 'sources']);
        Route::post('/api-tester/proxy', [ApiTesterController::class, 'proxy']);
    });
});
