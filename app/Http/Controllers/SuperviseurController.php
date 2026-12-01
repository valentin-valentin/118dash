<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Superviseur : page de supervision live faite par Fred (un fichier HTML autonome), servie telle quelle
 * sur /superviseur et alimentée par voxnode118 (contrat : voxnode118/docs/superviseur.md).
 *
 * - Le HTML est stocké dans le réglage superviseur_html (table settings), remplacé depuis le panel ; à défaut,
 *   le fichier livré dans resources/superviseur/default.html.
 * - Accès : session du panel, ou ?key= égal au réglage superviseur_key (clé par défaut ci-dessous).
 * - Le HTML de Fred n'est jamais modifié : un script de liaison est seulement ajouté avant le dernier </body>.
 *   Il pose les données du moment (window.__SUPERVISEUR_INITIAL__), appelle window.updateDashboard, puis relit
 *   /superviseur/data toutes les 5 s. Pour l'historique, il répond à window.onVoxnodeHistoryRequested(date)
 *   en lisant /superviseur/data?date= puis en appelant window.updateDashboardHistory(date, archive).
 *   Pour les appels d'un agent, il répond à window.onVoxnodeAgentCallsRequested(agentId, date) en lisant
 *   /superviseur/data?agent=&date= puis en appelant window.updateDashboardAgentCalls(agentId, date, calls[, erreur]).
 * - Isolement : la page est servie avec « Content-Security-Policy: sandbox allow-scripts » (sans allow-same-origin).
 *   Ses scripts tournent normalement (y compris en ligne) mais dans une origine à part : ils n'ont accès ni à la
 *   session ni aux cookies du panel. C'est pourquoi le script de liaison relit les données avec la clé.
 *   Pas d'autre directive CSP : les enregistrements MP3 (OVH S3, DigitalOcean Spaces) se lisent dans la page.
 *   allow-popups-to-escape-sandbox : la page d'un appel (callPageUrl, vn.118.ae) s'ouvre normalement, pas isolée.
 */
class SuperviseurController extends Controller
{
    private const DEFAULT_KEY = '7f3c9a1e5b2d48f6a0c4e8b1d9f2a6c3';

    private const DATA_TTL = 5;

    // Le serveur web du panel refuse les requêtes de plus d'1 Mo : le fichier est envoyé en une fois
    private const MAX_HTML_BYTES = 950 * 1024;

    public function show(Request $request): HttpResponse
    {
        abort_unless($this->allowed($request), 403);

        $data = $this->supervisorData();
        $html = $this->html();
        $script = $this->bindingScript($data['ok'] ? $data['data'] : null);
        $position = strripos($html, '</body>');
        $html = $position === false ? $html . $script : substr_replace($html, $script, $position, 0);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => 'sandbox allow-scripts allow-popups allow-popups-to-escape-sandbox allow-modals allow-downloads',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * Données au format de window.updateDashboard, relayées depuis voxnode118 (5 s de cache).
     * Lue par la page isolée (origine à part) : accès par la clé, réponse ouverte aux autres origines (CORS).
     */
    public function data(Request $request): HttpResponse|JsonResponse
    {
        abort_unless($this->allowed($request), 403);

        // Appels décrochés par un agent un jour donné (?agent=&date=)
        if ($request->has('agent')) {
            return $this->agentCalls((string) $request->query('agent'), (string) $request->query('date'));
        }

        // Archive d'une journée (?date=AAAA-MM-JJ) : 2 à 3 Mo, relayée sans être décodée
        if ($request->has('date')) {
            return $this->archive((string) $request->query('date'));
        }

        $data = $this->supervisorData();

        $response = $data['ok']
            ? response()->json($data['data'])
            : response()->json(['error' => $data['error']], 502);

        return $response->header('Access-Control-Allow-Origin', '*')->header('Cache-Control', 'no-store');
    }

    /**
     * Données du moment pour la page Live du panel (/data/live) : les mêmes que le Superviseur (même cache de 5 s),
     * sans ce que la page n'affiche pas (journal d'événements, derniers appels, listes par marque, source…),
     * pour ne pas relire près de 500 Ko toutes les 5 s. Les appels d'un agent se lisent à part (/superviseur/data?agent=&date=).
     */
    public function live(): JsonResponse
    {
        $data = $this->supervisorData();
        if (!$data['ok']) {
            return response()->json(['error' => $data['error']], 502);
        }
        $keep = ['date', 'generatedAt', 'service', 'platforms', 'day', 'yesterdaySameTime', 'hours', 'byHour', 'centers', 'teams', 'agentsSummary', 'agents'];

        return response()->json(array_intersect_key($data['data'], array_flip($keep)))->header('Cache-Control', 'no-store');
    }

    /**
     * Archive d'une journée, relayée depuis voxnode118 (?date=), gardée 10 min. Le corps est renvoyé tel quel :
     * pas de décodage ni ré-encodage d'un JSON de plusieurs Mo.
     */
    private function archive(string $date): HttpResponse|JsonResponse
    {
        $cors = ['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['error' => 'Date invalide (AAAA-MM-JJ attendu).'], 422, $cors);
        }

        $cached = Cache::get("superviseur:archive:{$date}");
        if (is_string($cached)) {
            return response($cached, 200, ['Content-Type' => 'application/json', ...$cors]);
        }

        $url = config('services.telephony_api.url');
        $token = config('services.telephony_api.token');
        if (!$url || !$token) {
            return response()->json(['error' => 'Archive indisponible'], 502, $cors);
        }
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(60)->get($url . '/supervisor', ['date' => $date]);
        } catch (Throwable) {
            return response()->json(['error' => 'Archive indisponible'], 502, $cors);
        }
        if (!$response->successful()) {
            // Message de l'API (422 : date future ou mal formée), sinon message générique
            $message = $response->json('error') ?? $response->json('message') ?? 'Archive indisponible';

            return response()->json(['error' => $message], $response->status() === 422 ? 422 : 502, $cors);
        }

        Cache::put("superviseur:archive:{$date}", $response->body(), 600);

        return response($response->body(), 200, ['Content-Type' => 'application/json', ...$cors]);
    }

    /**
     * Appels décrochés par un agent un jour donné, relayés depuis voxnode118 (/supervisor/agent-calls), gardés 30 s.
     * Agent et date vérifiés ici avant d'être transmis ; erreurs renvoyées avec le message de l'API.
     */
    private function agentCalls(string $agent, string $date): HttpResponse|JsonResponse
    {
        $cors = ['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store'];
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $agent)) {
            return response()->json(['error' => 'Agent invalide.'], 422, $cors);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['error' => 'Date invalide (AAAA-MM-JJ attendu).'], 422, $cors);
        }

        $cacheKey = "superviseur:agent-calls:{$agent}:{$date}";
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return response($cached, 200, ['Content-Type' => 'application/json', ...$cors]);
        }

        $url = config('services.telephony_api.url');
        $token = config('services.telephony_api.token');
        if (!$url || !$token) {
            return response()->json(['error' => 'Appels indisponibles'], 502, $cors);
        }
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(20)->get($url . '/supervisor/agent-calls', ['agent' => $agent, 'date' => $date]);
        } catch (Throwable) {
            return response()->json(['error' => 'Appels indisponibles'], 502, $cors);
        }
        if (!$response->successful()) {
            // Message {error} de l'API (404 : agent inconnu, 422 : date future ou mal formée), sinon message générique
            $message = $response->json('error');

            return $message
                ? response()->json(['error' => $message], in_array($response->status(), [404, 422], true) ? $response->status() : 502, $cors)
                : response()->json(['error' => 'Appels indisponibles'], 502, $cors);
        }

        Cache::put($cacheKey, $response->body(), 30);

        return response($response->body(), 200, ['Content-Type' => 'application/json', ...$cors]);
    }

    // ─── Réglages (page du panel) ─────────────────────────────────────────────────
    // Plan et décisions : docs/refonte/superviseur/plan.md. Le fichier en ligne, le fichier d'avant (un seul, pour revenir
    // en arrière) et la clé. Toutes les dates sont envoyées en heure de Paris (ISO 8601).

    private const FUNCTIONS = ['live' => 'updateDashboard', 'history' => 'updateDashboardHistory', 'agentCalls' => 'updateDashboardAgentCalls'];

    public function settings(): Response
    {
        return Inertia::render('SuperviseurSettings', [
            'file' => $this->fileInfo(),
            'previous' => $this->previousInfo(),
            'access' => $this->accessInfo(),
            'maxBytes' => self::MAX_HTML_BYTES,
            // Lus après l'affichage, chacun de son côté (l'API met jusqu'à 10 s à répondre)
            'direct' => Inertia::defer(fn () => $this->directInfo(), 'direct'),
            'guide' => Inertia::defer(fn () => $this->guideInfo(), 'guide'),
        ]);
    }

    /** Fichier en ligne, en téléchargement : superviseur-AAAA-MM-JJ.html (date de mise en ligne, Paris) ou superviseur-livre.html. */
    public function downloadHtml(): HttpResponse
    {
        $stored = $this->setting('superviseur_html');
        $at = $stored === null ? null : DB::table('settings')->where('key', 'superviseur_html')->value('updated_at');
        $name = $at ? 'superviseur-' . Carbon::parse($at, 'UTC')->setTimezone('Europe/Paris')->format('Y-m-d') . '.html' : 'superviseur-livre.html';

        return response($stored ?? $this->defaultHtml(), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Mise en ligne d'un fichier (multipart, champ « html » : le fichier choisi ou le texte collé), envoyé tel quel.
     * Mêmes règles que la fenêtre : 950 Ko au plus, <html ou <body, définition de updateDashboard. Le fichier remplacé
     * devient le fichier d'avant.
     */
    public function updateHtml(Request $request): JsonResponse
    {
        $file = $request->file('html');
        if (!$file || !$file->isValid()) {
            return response()->json(['message' => 'Aucun fichier reçu.'], 422);
        }
        $html = (string) file_get_contents($file->getRealPath());
        if ($refused = $this->refusal($html)) {
            return response()->json(['message' => $refused], 422);
        }

        // Un fichier identique au fichier en ligne est refusé : l'envoyer écraserait le fichier d'avant (le seul gardé) par une copie du fichier en ligne
        $same = DB::transaction(function () use ($html) {
            $current = DB::table('settings')->where('key', 'superviseur_html')->lockForUpdate()->first();
            $online = $this->asPrevious($current)['html'] ?? $this->defaultHtml();
            if (hash_equals(hash('sha256', $online), hash('sha256', $html))) {
                return true;
            }
            $this->saveJson('superviseur_html_previous', $this->asPrevious($current));
            $this->saveSetting('superviseur_html', $html);
            $this->saveSetting('superviseur_html_by', (string) auth()->user()?->email);
            DB::table('settings')->where('key', 'superviseur_html_restored')->delete();

            return false;
        });
        if ($same) {
            return response()->json(['message' => "C'est déjà le fichier en ligne."], 422);
        }
        Log::info('[Superviseur] Nouveau fichier (' . strlen($html) . ' octets)', ['user' => auth()->user()?->email]);

        return response()->json(['size' => strlen($html)]);
    }

    /**
     * Remise en ligne du fichier d'avant : les deux fichiers s'échangent (le fichier livré avec le panel compris). Mêmes
     * contrôles qu'une mise en ligne. Un fichier garde son nom (date et auteur de sa mise en ligne d'origine) ; la remise
     * est notée à part (superviseur_html_restored), effacée par la mise en ligne suivante.
     */
    public function restorePrevious(): JsonResponse
    {
        return DB::transaction(function () {
            $current = DB::table('settings')->where('key', 'superviseur_html')->lockForUpdate()->first();
            $previous = $this->previousRaw();
            if ($previous === null) {
                return response()->json(['message' => "Il n'y a pas de fichier d'avant."], 422);
            }
            $html = is_string($previous['html'] ?? null) ? $previous['html'] : null;
            if ($refused = $this->refusal($html ?? $this->defaultHtml())) {
                return response()->json(['message' => $refused], 422);
            }

            $this->saveJson('superviseur_html_previous', $this->asPrevious($current));
            if ($html === null) {
                DB::table('settings')->whereIn('key', ['superviseur_html', 'superviseur_html_by'])->delete();
            } else {
                $this->saveSetting('superviseur_html', $html);
                $this->saveSetting('superviseur_html_by', (string) ($previous['by'] ?? ''));
                DB::table('settings')->where('key', 'superviseur_html')->update(['updated_at' => $previous['at'] ?? now()]);
            }
            $this->saveJson('superviseur_html_restored', ['at' => now()->toDateTimeString(), 'by' => (string) auth()->user()?->email]);
            Log::info("[Superviseur] Fichier d'avant remis en ligne", ['user' => auth()->user()?->email]);

            return response()->json(['ok' => true]);
        });
    }

    public function updateKey(Request $request): JsonResponse
    {
        $validated = $request->validate(['key' => ['required', 'string', 'min:16', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/']], [
            'key.required' => 'Saisissez une clé.',
            'key.min' => 'La clé doit faire au moins 16 caractères.',
            'key.max' => 'La clé doit faire au plus 128 caractères.',
            'key.regex' => 'Lettres, chiffres, - et _ seulement.',
        ]);
        $key = $validated['key'];
        if (hash_equals(self::DEFAULT_KEY, $key)) {
            throw ValidationException::withMessages(['key' => 'Cette clé est celle livrée avec le panel.']);
        }
        if (hash_equals($this->key(), $key)) {
            throw ValidationException::withMessages(['key' => "C'est déjà la clé en cours."]);
        }
        DB::transaction(function () use ($key) {
            $this->saveSetting('superviseur_key', $key);
            $this->saveSetting('superviseur_key_by', (string) auth()->user()?->email);
        });
        Log::info('[Superviseur] Nouvelle clé d’accès', ['user' => auth()->user()?->email]);

        return response()->json(['access' => $this->accessInfo()]);
    }

    /**
     * Fonctions du contrat (guide § 1.2, 1.3, 1.3 bis) que le HTML **définit** : une affectation (`N =`, `N:`) ou une
     * déclaration (`function N(`), pas un simple appel ni une comparaison. Même règle dans le navigateur
     * (resources/js/lib/superviseur.js). Limite connue : une définition écrite dans un commentaire est comptée.
     *
     * @return array{live: bool, history: bool, agentCalls: bool}
     */
    public static function definedFunctions(string $html): array
    {
        $out = [];
        foreach (self::FUNCTIONS as $k => $name) {
            $n = preg_quote($name, '/');
            $out[$k] = (bool) preg_match('/\b' . $n . '\s*(?:=(?![=>])|:)|\bfunction\s+' . $n . '\s*\(/', $html);
        }

        return $out;
    }

    /** Raison du refus d'un fichier, ou null s'il peut être mis en ligne. */
    /**
     * Titre du fichier (balise <title>, qui porte en général sa version : « VOXNODE — Supervision Live V3.5.1 »), espaces
     * resserrées, ou null s'il n'en a pas. Même règle dans le navigateur (resources/js/lib/superviseur.js, htmlTitle).
     */
    public static function htmlTitle(string $html): ?string
    {
        if (!preg_match('~<title\b[^>]*>(.*?)</title>~is', $html, $m)) {
            return null;
        }
        $title = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $title === '' ? null : mb_substr($title, 0, 160);
    }

    private function refusal(string $html): ?string
    {
        $bytes = strlen($html);
        if ($bytes === 0) {
            return 'Le fichier est vide.';
        }
        if ($bytes > self::MAX_HTML_BYTES) {
            return 'Fichier trop gros : ' . number_format((int) ceil($bytes / 1024), 0, ',', ' ') . ' Ko (950 Ko au plus).';
        }
        if (stripos($html, '<html') === false && stripos($html, '<body') === false) {
            return "Ce n'est pas un fichier HTML (ni <html ni <body).";
        }
        if (!self::definedFunctions($html)['live']) {
            return "Ce fichier ne définit pas updateDashboard : la supervision n'afficherait aucune donnée.";
        }

        return null;
    }

    /** Le fichier en ligne (ligne superviseur_html, verrouillée par l'appelant) sous la forme du fichier d'avant. */
    private function asPrevious(?object $row): array
    {
        $html = $row ? json_decode((string) $row->value, true) : null;

        return is_string($html) && $html !== ''
            ? ['html' => $html, 'at' => $row->updated_at, 'by' => $this->setting('superviseur_html_by')]
            : ['html' => null, 'at' => null, 'by' => null];
    }

    /** @return array{html: ?string, at: ?string, by: ?string}|null */
    private function previousRaw(): ?array
    {
        $value = DB::table('settings')->where('key', 'superviseur_html_previous')->value('value');
        $decoded = $value === null ? null : json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function fileInfo(): array
    {
        $stored = $this->setting('superviseur_html');
        $html = $stored ?? $this->defaultHtml();

        return [
            'isDefault' => $stored === null,
            'size' => strlen($html),
            'sha256' => hash('sha256', $html),
            'title' => self::htmlTitle($html),
            'functions' => self::definedFunctions($html),
            'updatedAt' => $stored === null ? null : $this->paris(DB::table('settings')->where('key', 'superviseur_html')->value('updated_at')),
            'by' => $stored === null ? null : $this->setting('superviseur_html_by'),
            'restored' => $this->restoredInfo(),
        ];
    }

    /** Dernière remise en ligne du fichier en ligne (date de Paris, auteur), ou null s'il a été mis en ligne tel quel. */
    private function restoredInfo(): ?array
    {
        $value = DB::table('settings')->where('key', 'superviseur_html_restored')->value('value');
        $r = $value === null ? null : json_decode($value, true);

        return is_array($r) && !empty($r['at']) ? ['at' => $this->paris($r['at']), 'by' => ($r['by'] ?? null) ?: null] : null;
    }

    private function previousInfo(): ?array
    {
        $previous = $this->previousRaw();
        if ($previous === null) {
            return null;
        }
        $stored = is_string($previous['html'] ?? null) ? $previous['html'] : null;
        $html = $stored ?? $this->defaultHtml();

        return [
            'isDefault' => $stored === null,
            'size' => strlen($html),
            'title' => self::htmlTitle($html),
            'functions' => self::definedFunctions($html),
            'updatedAt' => $stored === null ? null : $this->paris($previous['at'] ?? null),
            'by' => $stored === null ? null : ($previous['by'] ?? null ?: null),
        ];
    }

    private function accessInfo(): array
    {
        $key = $this->key();
        $isDefault = hash_equals(self::DEFAULT_KEY, $key);

        return [
            'key' => $key,
            'isDefault' => $isDefault,
            'updatedAt' => $isDefault ? null : $this->paris(DB::table('settings')->where('key', 'superviseur_key')->value('updated_at')),
            'by' => $isDefault ? null : $this->setting('superviseur_key_by'),
        ];
    }

    /**
     * Le direct, vu par le relais du panel (même source et même cache de 5 s que Live) : heure d'assemblage de la réponse
     * par voxnode118 (generatedAt) et heure de cette lecture, ou la raison de l'échec.
     */
    private function directInfo(): array
    {
        $data = $this->supervisorData();
        if (!$data['ok']) {
            return ['error' => $data['error']];
        }
        $generated = $data['data']['generatedAt'] ?? null;

        return is_string($generated) && $generated !== ''
            ? ['generatedAt' => Carbon::parse($generated)->setTimezone('Europe/Paris')->toIso8601String(), 'readAt' => Carbon::now('Europe/Paris')->toIso8601String()]
            : ['error' => 'Réponse inattendue'];
    }

    /** Date UTC de la base → ISO 8601, heure de Paris. */
    private function paris(?string $utc): ?string
    {
        return $utc ? Carbon::parse($utc, 'UTC')->setTimezone('Europe/Paris')->toIso8601String() : null;
    }

    // ─── Interne ─────────────────────────────────────────────────────────────────

    private function allowed(Request $request): bool
    {
        if (auth()->check()) {
            return true;
        }
        $given = (string) $request->query('key', '');

        return $given !== '' && hash_equals($this->key(), $given);
    }

    private function key(): string
    {
        return $this->setting('superviseur_key') ?: self::DEFAULT_KEY;
    }

    private function html(): string
    {
        return $this->setting('superviseur_html') ?? $this->defaultHtml();
    }

    private function defaultHtml(): string
    {
        return (string) file_get_contents(resource_path('superviseur/default.html'));
    }

    /**
     * Guide des données (markdown), écrit par voxnode118 ; il évolue avec l'API : 5 min de cache, échecs non gardés
     * (chaque ouverture réessaie). {markdown} ou {error} avec la raison.
     */
    private function guideInfo(): array
    {
        $cached = Cache::get('superviseur:guide');
        if (is_string($cached)) {
            return ['markdown' => $cached];
        }
        $url = config('services.telephony_api.url');
        $token = config('services.telephony_api.token');
        if (!$url || !$token) {
            return ['error' => 'API téléphonie non configurée'];
        }
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(5)->get($url . '/supervisor/guide');
        } catch (Throwable) {
            return ['error' => 'API téléphonie injoignable'];
        }
        if (!$response->successful()) {
            return ['error' => "Erreur HTTP {$response->status()}"];
        }
        $markdown = $response->json('markdown');
        if (!is_string($markdown) || trim($markdown) === '') {
            return ['error' => 'Réponse inattendue'];
        }
        Cache::put('superviseur:guide', $markdown, 300);

        return ['markdown' => $markdown];
    }

    /** @return array{ok: bool, data?: mixed, error?: string} */
    private function supervisorData(): array
    {
        return Cache::remember('superviseur:data', self::DATA_TTL, function () {
            $url = config('services.telephony_api.url');
            $token = config('services.telephony_api.token');
            if (!$url || !$token) {
                return ['ok' => false, 'error' => 'API téléphonie non configurée'];
            }
            try {
                // voxnode118 met 2 à 5 s à répondre : 10 s avant d'abandonner (relu au plus toutes les 5 s, cache partagé)
                $response = Http::withToken($token)->acceptJson()->timeout(10)->get($url . '/supervisor');
            } catch (Throwable) {
                return ['ok' => false, 'error' => 'API téléphonie injoignable'];
            }
            $json = $response->json();
            if (!$response->successful() || !is_array($json['agents'] ?? null)) {
                return ['ok' => false, 'error' => $response->successful() ? 'Réponse inattendue' : "Erreur HTTP {$response->status()}"];
            }

            return ['ok' => true, 'data' => $json];
        });
    }

    /**
     * Script ajouté avant </body>. Sans données valides, window.updateDashboard n'est jamais appelé : un cache
     * « Données indisponibles » masque les données de démonstration du template.
     */
    private function bindingScript(mixed $initial): string
    {
        $json = fn ($value) => json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        $key = $json($this->key());
        $data = $json($initial);

        return <<<HTML
<script>
/* Liaison 118dash : données du moment, puis relecture toutes les 5 s (ajouté par le panel, hors fichier de Fred) */
(function () {
  var KEY = {$key};
  var received = false;
  var cover = null;
  function showCover(on) {
    if (on && !cover) {
      cover = document.createElement('div');
      cover.setAttribute('style', 'position:fixed;inset:0;z-index:2147483647;display:flex;align-items:center;justify-content:center;background:#fff;color:#374151;font:600 18px system-ui,sans-serif');
      cover.textContent = 'Données indisponibles';
      document.body.appendChild(cover);
    } else if (!on && cover) {
      cover.remove();
      cover = null;
    }
  }
  function apply(data) {
    if (!data || !Array.isArray(data.agents) || typeof window.updateDashboard !== 'function') return false;
    window.updateDashboard(data);
    received = true;
    showCover(false);
    return true;
  }
  // Archives : le template demande une journée, on la lit avec la clé puis on la lui rend (une requête à la fois par date)
  var pendingDays = {};
  window.onVoxnodeHistoryRequested = function (day) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(day) || pendingDays[day]) return;
    pendingDays[day] = true;
    fetch('/superviseur/data?date=' + encodeURIComponent(day) + '&key=' + encodeURIComponent(KEY), { cache: 'no-store', credentials: 'omit' })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (body) {
          if (!r.ok) throw new Error(body.error || 'Archive indisponible');
          return body;
        });
      })
      .then(function (snapshot) { window.updateDashboardHistory(day, snapshot); })
      .catch(function (err) { window.updateDashboardHistory(day, null, (err && err.message) || 'Archive indisponible'); })
      .then(function () { delete pendingDays[day]; });
  };
  // Appels d'un agent un jour donné : une requête par demande du template (une à la fois par agent et date) ;
  // la réponse rappelle toujours l'agent et la date demandés
  var pendingAgentCalls = {};
  window.onVoxnodeAgentCallsRequested = function (agentId, day) {
    if (typeof window.updateDashboardAgentCalls !== 'function') return;
    if (!/^[A-Za-z0-9_-]{1,40}$/.test(agentId) || !/^\d{4}-\d{2}-\d{2}$/.test(day)) {
      window.updateDashboardAgentCalls(agentId, day, null, 'Agent ou date invalide');
      return;
    }
    var id = agentId + '|' + day;
    if (pendingAgentCalls[id]) return;
    pendingAgentCalls[id] = true;
    fetch('/superviseur/data?agent=' + encodeURIComponent(agentId) + '&date=' + encodeURIComponent(day) + '&key=' + encodeURIComponent(KEY), { cache: 'no-store', credentials: 'omit' })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (body) {
          if (!r.ok) throw new Error(body.error || 'Appels indisponibles');
          return body;
        });
      })
      .then(function (body) { window.updateDashboardAgentCalls(agentId, day, Array.isArray(body.calls) ? body.calls : []); })
      .catch(function (err) { window.updateDashboardAgentCalls(agentId, day, null, (err && err.message) || 'Appels indisponibles'); })
      .then(function () { delete pendingAgentCalls[id]; });
  };
  window.__SUPERVISEUR_INITIAL__ = {$data};
  if (!apply(window.__SUPERVISEUR_INITIAL__)) showCover(true);
  setInterval(function () {
    fetch('/superviseur/data?key=' + encodeURIComponent(KEY), { cache: 'no-store', credentials: 'omit' })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
      .then(function (data) { if (!apply(data) && !received) showCover(true); })
      .catch(function () { if (!received) showCover(true); });
  }, 5000);
})();
</script>

HTML;
    }

    private function setting(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->value('value');
        $decoded = $value === null ? null : json_decode($value, true);

        return is_string($decoded) && $decoded !== '' ? $decoded : null;
    }

    private function saveSetting(string $key, string $value): void
    {
        $this->saveJson($key, $value);
    }

    /** settings.value est une colonne json (json_valid en prod) : chaîne ou objet encodés en JSON. */
    private function saveJson(string $key, mixed $value): void
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $updated = DB::table('settings')->where('key', $key)->update(['value' => $encoded, 'updated_at' => now()]);
        if (!$updated && !DB::table('settings')->where('key', $key)->exists()) {
            DB::table('settings')->insert(['key' => $key, 'value' => $encoded, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
