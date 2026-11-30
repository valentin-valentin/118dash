<?php

use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\ApiTesterController;
use App\Http\Controllers\AssignmentHistoryController;
use App\Http\Controllers\BlacklistController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\CallcenterPerformanceController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PartnerStatsController;
use App\Http\Controllers\PhonenumberController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\RejectedCallController;
use App\Http\Controllers\AgentAlertController;
use App\Http\Controllers\CallReviewController;
use App\Http\Controllers\PilotageController;
use App\Http\Controllers\WaitLossController;
use App\Http\Controllers\RoutingLogController;
use App\Http\Controllers\RsvaAuditController;
use App\Http\Controllers\SipServerController;
use App\Http\Controllers\SoftphoneController;
use App\Http\Controllers\SoftphoneTesterController;
use App\Http\Controllers\SourceController;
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

Route::redirect('/', '/dashboard');

Route::middleware(['auth'])->group(function () {

    // ── Pages (Inertia) ───────────────────────────────────────────────────────
    // Dashboard complet ; à côté, le dashboard mini (appels de 10 s et plus, durée affichée, revenu par appel), gardé sous le coude.
    // /dashboard-full : l'ancienne adresse du dashboard complet
    Route::get('/dashboard', fn () => Inertia::render('Dashboard'))->name('dashboard');
    Route::get('/dashboard-mini', [OverviewController::class, 'index'])->name('dashboard.mini');
    Route::redirect('/dashboard-full', '/dashboard');
    Route::get('/calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('/calls/export', [CallController::class, 'export'])->name('calls.export');
    Route::get('/calls/{call}', [CallController::class, 'show'])->name('calls.show');

    Route::get('/providers', [ProviderController::class, 'index'])->name('providers.index');
    Route::get('/providers/create', [ProviderController::class, 'create'])->name('providers.create');
    Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
    Route::get('/providers/{provider}/edit', [ProviderController::class, 'edit'])->name('providers.edit');
    Route::put('/providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');

    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');

    Route::get('/sources', [SourceController::class, 'index'])->name('sources.index');
    Route::get('/sources/create', [SourceController::class, 'create'])->name('sources.create');
    Route::post('/sources', [SourceController::class, 'store'])->name('sources.store');
    Route::get('/sources/{source}/edit', [SourceController::class, 'edit'])->name('sources.edit');
    Route::put('/sources/{source}', [SourceController::class, 'update'])->name('sources.update');

    Route::get('/phonenumbers', [PhonenumberController::class, 'index'])->name('phonenumbers.index');
    Route::get('/phonenumbers/audit-rsva', [RsvaAuditController::class, 'index'])->name('phonenumbers.rsva-audit');
    Route::get('/phonenumbers/create', [PhonenumberController::class, 'create'])->name('phonenumbers.create');
    Route::post('/phonenumbers', [PhonenumberController::class, 'store'])->name('phonenumbers.store');
    Route::get('/phonenumbers/{phonenumber}/edit', [PhonenumberController::class, 'edit'])->name('phonenumbers.edit');
    Route::put('/phonenumbers/{phonenumber}', [PhonenumberController::class, 'update'])->name('phonenumbers.update');

    Route::get('/sip-server', [SipServerController::class, 'index'])->name('sip-server.index');
    Route::get('/softphone/history', [SoftphoneController::class, 'history'])->name('softphone.history');
    Route::get('/sip-server/settings', [SipServerController::class, 'settings'])->name('sip-server.settings');
    Route::get('/callcenter-performance', [CallcenterPerformanceController::class, 'index'])->name('callcenter-performance.index');
    Route::get('/callcenter-performance/report', [CallcenterPerformanceController::class, 'report'])->name('callcenter-performance.report');

    Route::get('/blacklists', [BlacklistController::class, 'index'])->name('blacklists.index');
    Route::get('/blacklists/create', [BlacklistController::class, 'create'])->name('blacklists.create');
    Route::post('/blacklists', [BlacklistController::class, 'store'])->name('blacklists.store');
    Route::get('/blacklists/{blacklist}/edit', [BlacklistController::class, 'edit'])->name('blacklists.edit');
    Route::put('/blacklists/{blacklist}', [BlacklistController::class, 'update'])->name('blacklists.update');

    Route::get('/assignment-history', [AssignmentHistoryController::class, 'index'])->name('assignment-history.index');

    Route::get('/rejected-calls', [RejectedCallController::class, 'index'])->name('rejected-calls.index');
    Route::get('/calls-to-review', [CallReviewController::class, 'index'])->name('calls-to-review.index');
    Route::get('/agent-alerts', [AgentAlertController::class, 'index'])->name('agent-alerts.index');
    Route::get('/wait-loss', [WaitLossController::class, 'index'])->name('wait-loss.index');
    Route::get('/pilotage', [PilotageController::class, 'index'])->name('pilotage.index');
    Route::redirect('/staffing', '/pilotage');
    Route::get('/assistant', [AssistantController::class, 'index'])->name('assistant.index');
    Route::get('/superviseur/settings', [SuperviseurController::class, 'settings'])->name('superviseur.settings');
    Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
    Route::get('/brands/create', [BrandController::class, 'create'])->name('brands.create');
    Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
    Route::get('/brands/transfer-check', [BrandCheckController::class, 'index'])->name('brands.transfer-check');
    Route::get('/brands/requests', [BrandRequestController::class, 'index'])->name('brands.requests');
    Route::get('/brands/triage', [BrandRequestController::class, 'triagePage'])->name('brands.triage');
    Route::get('/brands/requests/{key}', [BrandRequestController::class, 'show'])->where('key', '[a-z0-9]+')->name('brands.requests.show');
    Route::get('/brands/{brand}/edit', [BrandController::class, 'edit'])->name('brands.edit');
    Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');

    Route::get('/routing-logs', [RoutingLogController::class, 'index'])->name('routing-logs.index');
    Route::get('/routing-logs/{routingLog}', [RoutingLogController::class, 'show'])->name('routing-logs.show');

    Route::get('/api-tester', [ApiTesterController::class, 'index'])->name('api-tester.index');
    Route::get('/softphone-tester', [SoftphoneTesterController::class, 'index'])->name('softphone-tester.index');

    Route::get('/soldes', [SourcePaymentController::class, 'index'])->name('soldes.index');

    // ── Data endpoints (XHR / JSON) ───────────────────────────────────────────
    // All return JSON for Vue XHR calls. Add your routes here.
    Route::prefix('data')->group(function () {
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
        Route::get('/calls/stats', [CallController::class, 'stats']);
        Route::get('/calls/filter-options', [CallController::class, 'filterOptions']);
        Route::post('/calls/clear-filter-cache', [CallController::class, 'clearFilterCache']);
        Route::get('/calls', [CallController::class, 'data']);
        Route::get('/calls/summary', [CallController::class, 'summary']);
        Route::get('/calls/{call}/detail', [CallController::class, 'detail'])->whereNumber('call');

        Route::get('/providers/stats', [ProviderController::class, 'stats']);
        Route::get('/providers', [ProviderController::class, 'data']);
        Route::get('/providers/selfhosted', [ProviderController::class, 'selfhostedList']);

        Route::get('/companies/stats', [CompanyController::class, 'stats']);
        Route::get('/companies', [CompanyController::class, 'data']);

        Route::get('/sources/stats', [SourceController::class, 'stats']);
        Route::get('/sources/balances', [SourceController::class, 'balances']);
        Route::get('/sources', [SourceController::class, 'data']);
        Route::post('/sources/generate-partner-url', [SourceController::class, 'generatePartnerUrl']);
        Route::get('/sources/{source}/recalculate', [SourcePaymentController::class, 'recalculatePreview']);
        Route::post('/sources/{source}/sync-solde', [SourcePaymentController::class, 'syncSolde']);

        Route::get('/source-payments', [SourcePaymentController::class, 'data']);
        Route::get('/source-payments/filter-options', [SourcePaymentController::class, 'filterOptions']);
        Route::post('/source-payments', [SourcePaymentController::class, 'store']);
        Route::post('/source-payments/transfer', [SourcePaymentController::class, 'transfer']);

        Route::get('/phonenumbers/stats', [PhonenumberController::class, 'stats']);
        Route::get('/phonenumbers/filter-options', [PhonenumberController::class, 'filterOptions']);
        Route::get('/phonenumbers/has-invalid-routing', [PhonenumberController::class, 'hasInvalidRouting']);
        Route::get('/phonenumbers', [PhonenumberController::class, 'data']);
        Route::post('/phonenumbers/bulk-delete', [PhonenumberController::class, 'bulkDelete']);
        Route::post('/phonenumbers/bulk-restore', [PhonenumberController::class, 'bulkRestore']);
        Route::post('/phonenumbers/bulk-update', [PhonenumberController::class, 'bulkUpdate']);
        Route::post('/phonenumbers/bulk-update-source', [PhonenumberController::class, 'bulkUpdateSource']);
        Route::post('/phonenumbers/bulk-assign', [PhonenumberController::class, 'bulkAssign']);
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
        Route::get('/sip/sounds/{name}', [SipServerController::class, 'sound']);
        Route::post('/sip/trusted-ips', [SipServerController::class, 'addIp']);
        Route::delete('/sip/trusted-ips/{ip}', [SipServerController::class, 'deleteIp'])->where('ip', '.*');
        Route::post('/sip/sounds/chunk', [SipServerController::class, 'uploadSoundChunk']);
        Route::get('/sip/sounds/chunk/{uploadId}', [SipServerController::class, 'uploadSoundStatus']);
        Route::delete('/sip/sounds/{name}', [SipServerController::class, 'deleteSound']);
        Route::put('/sip/playlist', [SipServerController::class, 'updatePlaylist']);
        Route::put('/sip/welcome', [SipServerController::class, 'updateWelcome']);
        Route::get('/telephony', [TelephonyController::class, 'status']);
        Route::get('/telephony/network', [TelephonyController::class, 'network']);
        Route::get('/telephony/carriers', [TelephonyController::class, 'carriers']);
        Route::get('/telephony/break-advice', [TelephonyController::class, 'breakAdvice']);
        Route::put('/telephony/settings', [TelephonyController::class, 'updateSettings']);
        Route::put('/telephony/agents/{agent}', [TelephonyController::class, 'updateAgent'])->whereNumber('agent');

        Route::get('/callcenter-performance', [CallcenterPerformanceController::class, 'data']);
        Route::get('/callcenter-performance/agent', [CallcenterPerformanceController::class, 'agentDaily']);
        Route::get('/callcenter-performance/csv', [CallcenterPerformanceController::class, 'csv']);

        Route::get('/blacklists/stats', [BlacklistController::class, 'stats']);
        Route::get('/blacklists/filter-options', [BlacklistController::class, 'filterOptions']);
        Route::get('/blacklists', [BlacklistController::class, 'data']);
        Route::post('/blacklists/bulk-import', [BlacklistController::class, 'bulkImport']);
        Route::delete('/blacklists/{blacklist}', [BlacklistController::class, 'destroy']);

        Route::get('/assignment-history/stats', [AssignmentHistoryController::class, 'stats']);
        Route::get('/assignment-history/filter-options', [AssignmentHistoryController::class, 'filterOptions']);
        Route::get('/assignment-history', [AssignmentHistoryController::class, 'data']);

        Route::get('/calls-to-review', [CallReviewController::class, 'data']);
        Route::get('/calls-to-review/reported-today', [CallReviewController::class, 'reportedToday']);
        Route::get('/agent-alerts', [AgentAlertController::class, 'data']);
        Route::get('/agent-alerts/agent', [AgentAlertController::class, 'agent']);
        Route::get('/calls-to-review/{id}', [CallReviewController::class, 'detail'])->whereNumber('id');
        Route::get('/rejected-calls/daily-breakdown', [RejectedCallController::class, 'dailyBreakdown']);
        Route::get('/wait-loss', [WaitLossController::class, 'data']);
        Route::get('/pilotage', [PilotageController::class, 'data']);
        Route::put('/superviseur/html', [SuperviseurController::class, 'updateHtml']);
        Route::put('/superviseur/key', [SuperviseurController::class, 'updateKey']);
        Route::get('/brands', [BrandController::class, 'data']);
        Route::get('/brands/stats', [BrandController::class, 'stats']);
        Route::get('/brand-requests', [BrandRequestController::class, 'data']);
        Route::get('/brand-requests/count', [BrandRequestController::class, 'count']);
        Route::get('/brand-requests/triage', [BrandRequestController::class, 'triage']);
        Route::get('/brand-requests/phone-check', [BrandRequestController::class, 'phoneCheck']);
        Route::post('/brand-requests/link', [BrandRequestController::class, 'link']);
        Route::post('/brand-requests/create', [BrandRequestController::class, 'create']);
        Route::post('/brand-requests/ignore', [BrandRequestController::class, 'ignore']);
        Route::post('/brand-requests/{id}/reopen', [BrandRequestController::class, 'reopen'])->whereNumber('id');
        Route::get('/brand-requests/{key}', [BrandRequestController::class, 'detail'])->where('key', '[a-z0-9]+');
        Route::get('/brand-checks', [BrandCheckController::class, 'data']);
        Route::post('/brand-checks/measure', [BrandCheckController::class, 'measure']);
        Route::put('/brand-checks/check', [BrandCheckController::class, 'check']);
        Route::get('/assistant/conversations', [AssistantController::class, 'conversations']);
        Route::get('/assistant/conversations/{id}', [AssistantController::class, 'show'])->whereNumber('id');
        Route::post('/assistant/ask', [AssistantController::class, 'ask']);
        Route::get('/assistant/runs/{runId}', [AssistantController::class, 'run'])->whereUuid('runId');
        Route::get('/rejected-calls/details', [RejectedCallController::class, 'details']);

        Route::get('/routing-logs/stats', [RoutingLogController::class, 'stats']);
        Route::get('/routing-logs/filter-options', [RoutingLogController::class, 'filterOptions']);
        Route::get('/routing-logs/has-errors', [RoutingLogController::class, 'hasErrors']);
        Route::get('/routing-logs', [RoutingLogController::class, 'data']);

        Route::get('/api-tester/sources', [ApiTesterController::class, 'sources']);
        Route::post('/api-tester/proxy', [ApiTesterController::class, 'proxy']);
    });
});
