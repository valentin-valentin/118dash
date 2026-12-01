<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Testeurs (page Testers.vue, vue « Appel de test ») : le panel joue le client et appelle notre serveur SIP
 * (sip:test@…, en-têtes X-Test-*). L'appel suit le vrai parcours et ne fait sonner que les comptes de test (file « test »).
 *   - comptes de test et raccourcis : GET /softphone-tester de voxnode118 ; état réel des téléphones : GET /agents du
 *     serveur SIP (réponse de voxnode118, Q9 : « registered » de voxnode118 vient du ping et reste figé sans lui) ;
 *   - suivi : GET /calls du serveur SIP, seulement les appels du testeur (caller_name = TEST, même linkedid) ;
 *   - raccrocher côté serveur : POST /calls/{uniqueid}/hangup, seulement sur un appel du testeur.
 * Plan : docs/refonte/testeurs/plan.md.
 */
class SoftphoneTesterController extends Controller
{
    /** Numéro interdit pour les tests (règle du projet) : comparé sur ses 9 derniers chiffres. */
    public const FORBIDDEN = '891242331';

    /** Numéro à utiliser pour un test réel. */
    public const TEST_NUMBER = '+33891244993';

    public function index(): Response
    {
        return Inertia::render('Testers');
    }

    public function data(): JsonResponse
    {
        abort_unless(config('services.telephony_api.url') && config('services.telephony_api.token'), 503, 'API de téléphonie non configurée');
        try {
            $response = Http::withToken(config('services.telephony_api.token'))->acceptJson()->timeout(10)
                ->get(rtrim(config('services.telephony_api.url'), '/').'/softphone-tester');
        } catch (ConnectionException) {
            return response()->json(['message' => 'Impossible de joindre le serveur des réglages de téléphonie.'], 502);
        }
        if (!$response->successful()) {
            return response()->json(['message' => $response->json('message') ?? "Erreur HTTP {$response->status()}"], 502);
        }
        $json = $response->json();

        // État réel des téléphones des comptes de test, vu par Asterisk (enregistré, en appel, en pause dans la file)
        $sip = null;
        $sipError = null;
        try {
            if (!config('services.sip_api.url') || !config('services.sip_api.token')) {
                throw new \RuntimeException('API du serveur SIP non configurée');
            }
            $agents = $this->sipApi()->get('/agents');
            if ($agents->successful()) {
                $sip = collect($agents->json('agents') ?? [])->keyBy('username');
            } else {
                $sipError = "Erreur HTTP {$agents->status()}";
            }
        } catch (ConnectionException) {
            $sipError = 'Serveur SIP injoignable';
        } catch (\RuntimeException $e) {
            $sipError = $e->getMessage();
        }
        $testers = collect($json['testers'] ?? [])->map(function ($t) use ($sip) {
            $s = $sip?->get($t['username']);
            $t['sip'] = $sip === null ? null : [
                'registered' => (bool) ($s['registered'] ?? false),
                'unreachable' => ($s['contact_status'] ?? null) === 'Unreachable',
                'inCall' => (bool) ($s['in_call'] ?? false),
                'paused' => (bool) ($s['paused'] ?? false),
            ];

            return $t;
        })->values();

        $presets = $json['presets'] ?? [];
        $allowed = fn ($n) => !self::isForbidden($n['number'] ?? '');

        // Nos numéros : numéro test, 08 91 24 49 93, 118 500, 118 808, puis les numéros routés récemment avec leur source
        // (ou leur company sans source), lues en base ; le numéro interdit est retiré
        $routed = collect($presets['numbers'] ?? [])->filter($allowed)
            ->reject(fn ($n) => in_array($n['number'], [$json['testCalled'] ?? '', '118500', '118808', self::TEST_NUMBER], true))
            ->pluck('number')->values();
        $owners = DB::table('phonenumbers')->leftJoin('sources', 'sources.id', '=', 'phonenumbers.source_id')
            ->leftJoin('companies', 'companies.id', '=', 'phonenumbers.company_id')
            ->whereNull('phonenumbers.deleted_at')->whereIn('phonenumbers.phonenumber', $routed)
            ->get(['phonenumbers.phonenumber', 'sources.name as source', 'companies.name as company'])->keyBy('phonenumber');
        $numbers = collect([
            ['number' => $json['testCalled'] ?? '+33000000000', 'kind' => 'test'],
            ['number' => self::TEST_NUMBER, 'kind' => 'usual'],
            ['number' => '118500', 'kind' => 'short'],
            ['number' => '118808', 'kind' => 'short'],
        ])->concat($routed->map(fn ($n) => [
            'number' => $n,
            'kind' => 'routed',
            'source' => $owners[$n]->source ?? null,
            'company' => $owners[$n]->company ?? null,
        ]))->values();

        return response()->json([
            'testCalled' => $json['testCalled'] ?? '+33000000000',
            'testers' => $testers,
            'sipError' => $sipError,
            'presets' => [
                'blacklisted' => collect($presets['blacklisted'] ?? [])->filter($allowed)->values(),
                'recentCallers' => collect($presets['recentCallers'] ?? [])->filter($allowed)->values(),
                'numbers' => $numbers,
            ],
        ]);
    }

    /** Canaux des appels du testeur en cours, groupés par linkedid. */
    public function calls(): JsonResponse
    {
        try {
            $channels = $this->testChannels();
        } catch (ConnectionException) {
            return response()->json(['message' => 'Serveur SIP injoignable'], 502);
        }

        return response()->json(['channels' => $this->withBrands($channels), 'at' => now()->toIso8601String()]);
    }

    /**
     * Marque du numéro de transfert (remarque O7, tour 2) : pendant un transfert, le canal client passe dans le contexte
     * « transfer » ou « transfer-announce » et son exten est le numéro de la marque choisie. On lit la marque de ce numéro
     * dans `brands.phonenumber` (marque active d'abord) ; aucun nom si le numéro n'est celui d'aucune marque.
     */
    private function withBrands(array $channels): array
    {
        $e164 = function (?string $v): ?string {
            $d = preg_replace('/\D/', '', (string) $v);
            if (str_starts_with((string) $v, '+')) return '+'.$d;
            if (strlen($d) === 10 && $d[0] === '0') return '+33'.substr($d, 1);
            if (strlen($d) === 11 && str_starts_with($d, '33')) return '+'.$d;

            return strlen($d) >= 9 ? '+'.$d : null;
        };
        $numbers = collect($channels)
            ->filter(fn ($c) => in_array($c['context'] ?? null, ['transfer', 'transfer-announce'], true))
            ->map(fn ($c) => $e164($c['exten'] ?? null))->filter()->unique()->values();
        if ($numbers->isEmpty()) {
            return $channels;
        }
        $names = DB::table('brands')->whereIn('phonenumber', $numbers)->orderByDesc('enabled')->get(['phonenumber', 'name'])
            ->unique('phonenumber')->pluck('name', 'phonenumber');

        return array_map(function ($c) use ($e164, $names) {
            $n = in_array($c['context'] ?? null, ['transfer', 'transfer-announce'], true) ? $e164($c['exten'] ?? null) : null;

            return $n && isset($names[$n]) ? $c + ['brand' => $names[$n]] : $c;
        }, $channels);
    }

    /**
     * Raccroche tous les canaux d'un appel du testeur (appel bloqué). Compte les canaux vraiment raccrochés : réponse 2xx,
     * ou 404 (canal déjà parti entre le relevé et la demande). Aucun raccroché : 502 avec le premier code reçu.
     */
    public function hangup(string $linkedid): JsonResponse
    {
        abort_unless(preg_match('/^[\d.]+$/', $linkedid), 422, 'Identifiant d\'appel invalide');
        $done = 0;
        $failed = [];
        try {
            $channels = collect($this->testChannels())->where('linkedid', $linkedid);
            abort_if($channels->isEmpty(), 404, 'Appel de test introuvable ou déjà terminé');
            foreach ($channels as $channel) {
                $r = $this->sipApi()->post('/calls/'.rawurlencode($channel['uniqueid']).'/hangup');
                if ($r->successful() || $r->status() === 404) {
                    $done++;
                } else {
                    $failed[] = $r->status();
                }
            }
        } catch (ConnectionException) {
            return response()->json(['message' => 'Serveur SIP injoignable'], 502);
        }
        // Appelé : l'exten du canal client tant qu'il est en from-providers ; après un transfert, c'est le numéro de la marque
        $client = $channels->firstWhere('caller_name', 'TEST');
        $called = ($client['context'] ?? null) === 'from-providers' ? ($client['exten'] ?? null) : (isset($client['exten']) ? "transféré vers {$client['exten']}" : null);
        Log::info('[Testeurs] appel de test raccroché côté serveur', [
            'linkedid' => $linkedid,
            'caller' => $client['caller'] ?? null,
            'called' => $called,
            'channels' => $channels->count(),
            'hung_up' => $done,
            'failed' => $failed,
            'user' => auth()->user()?->email,
        ]);
        if ($done === 0) {
            return response()->json(['message' => 'Le serveur SIP a refusé de raccrocher (HTTP '.($failed[0] ?? '?').')', 'hungUp' => 0, 'failed' => count($failed)], 502);
        }

        return response()->json(['hungUp' => $done, 'failed' => count($failed)]);
    }

    public static function isForbidden(?string $number): bool
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        return strlen($digits) >= 9 && substr($digits, -9) === self::FORBIDDEN;
    }

    /** Canaux du serveur SIP qui appartiennent à un appel du testeur (un canal caller_name = TEST dans le linkedid). */
    private function testChannels(): array
    {
        $channels = $this->sipApi()->get('/calls')->json('calls') ?? [];
        $testIds = collect($channels)->where('caller_name', 'TEST')->map(fn ($c) => $c['linkedid'] ?? $c['uniqueid'])->unique()->all();

        return collect($channels)->filter(fn ($c) => in_array($c['linkedid'] ?? $c['uniqueid'], $testIds, true))->values()->all();
    }

    private function sipApi()
    {
        abort_unless(config('services.sip_api.url') && config('services.sip_api.token'), 503, 'API du serveur SIP non configurée');

        return Http::withToken(config('services.sip_api.token'))->acceptJson()->timeout(10)->baseUrl(config('services.sip_api.url'));
    }
}
