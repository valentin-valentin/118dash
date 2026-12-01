<?php

namespace App\Http\Controllers;

use App\Services\StatsAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

use function Illuminate\Support\defer;

/**
 * Assistant : questions sur les stats posées à Claude, avec l'historique de toutes les conversations.
 * Plan et décisions : docs/refonte/assistant/plan.md (§ 6 défauts corrigés, § 7 recherche, § 13 C3-C5).
 *
 * Une conversation = une ligne de assistant_conversations : « messages » est l'échange au format de l'API (renvoyé tel quel à
 * Claude), « turns » une entrée par question (auteur, envoi, fin, statut, coût, résultats affichés des requêtes).
 */
class AssistantController extends Controller
{
    // Durée de vie d'un traitement dans le cache
    private const RUN_TTL = 6 * 3600;
    // Traitement sans nouvelle étape depuis ce délai : déclaré arrêté (processus PHP mort). Borne technique : la plus longue
    // étape possible est un appel à Claude (600 s, 2 reprises : 3 × 600 s), plus une marge
    private const STALE_AFTER = 35 * 60;
    // Conversations par page de la liste
    private const PAGE = 100;
    // Réponse perdue : le processus s'est arrêté sans rien enregistrer (même texte en direct et après rechargement)
    private const LOST = "La réponse s'est interrompue sur le serveur.";

    public function index(): Response
    {
        return Inertia::render('Assistant', ['pages' => array_keys(StatsAssistant::PAGES)]);
    }

    /**
     * Liste des conversations, par dernière activité. ?q= : recherche sur ce qui se lit (titre, questions, réponses, textes de
     * Claude, objets des requêtes) et le nom des auteurs, sans casse ni accents. ?before=<iso>,<id> : page suivante.
     */
    public function conversations(Request $request): JsonResponse
    {
        $q = self::fold((string) $request->query('q', ''));
        [$beforeAt, $beforeId] = array_pad(explode(',', (string) $request->query('before', ''), 2), 2, null);

        $base = DB::table('assistant_conversations as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id');
        $cols = ['c.id', 'c.title', 'c.updated_at', 'u.name as user_name'];

        if ($q === '') {
            $total = (clone $base)->count();
            $page = (clone $base)
                ->when($beforeAt && $beforeId, fn ($w) => $w->where(fn ($x) => $x
                    ->where('c.updated_at', '<', Carbon::parse($beforeAt))
                    ->orWhere(fn ($y) => $y->where('c.updated_at', Carbon::parse($beforeAt))->where('c.id', '<', (int) $beforeId))))
                ->orderByDesc('c.updated_at')->orderByDesc('c.id')
                ->limit(self::PAGE + 1)->get($cols);
        } else {
            // Filtre en PHP sur le texte visible : la table reste petite (plan § 7)
            $authors = DB::table('users')->pluck('name', 'id');
            $found = (clone $base)->orderByDesc('c.updated_at')->orderByDesc('c.id')->get([...$cols, 'c.messages', 'c.turns'])
                ->filter(function ($c) use ($q, $authors) {
                    $turns = json_decode($c->turns ?? '[]', true) ?: [];
                    $names = array_map(fn ($t) => $authors[$t['user_id'] ?? 0] ?? '', $turns);
                    // Questions dont la réponse est perdue : absentes de « messages », gardées dans leur entrée
                    $lost = array_map(fn ($t) => in_array($t['status'] ?? null, ['running', 'lost'], true) ? ($t['question'] ?? '') : '', $turns);
                    $text = implode("\n", [$c->title, $c->user_name, ...$names, ...$lost, ...$this->visibleText(json_decode($c->messages, true) ?: [])]);

                    return str_contains(self::fold($text), $q);
                })->values();
            $total = $found->count();
            $page = $found->filter(fn ($c) => ! ($beforeAt && $beforeId) || $c->updated_at < Carbon::parse($beforeAt)->format('Y-m-d H:i:s')
                || ($c->updated_at == Carbon::parse($beforeAt)->format('Y-m-d H:i:s') && $c->id < (int) $beforeId))
                ->take(self::PAGE + 1)->values();
        }

        // running_by : auteur de la question en cours (infobulle de « en cours »), qui n'est pas toujours le créateur
        $rows = $page->take(self::PAGE)->map(function ($c) {
            $runId = self::activeRun($c->id);

            return [
                'id' => $c->id,
                'title' => $c->title,
                'user_name' => $c->user_name,
                'updated_at' => self::iso($c->updated_at),
                'running' => $runId !== null,
                'running_by' => $runId ? (Cache::get(self::runKey($runId))['user_name'] ?? null) : null,
            ];
        });

        return response()->json(['total' => $total, 'rows' => $rows, 'more' => $page->count() > self::PAGE]);
    }

    public function show(int $id): JsonResponse
    {
        $c = DB::table('assistant_conversations as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.id', $id)
            ->first(['c.id', 'c.title', 'c.messages', 'c.turns', 'c.cost_usd', 'u.name as user_name']);
        abort_unless($c, 404, 'Conversation introuvable.');

        $messages = json_decode($c->messages, true) ?: [];
        $runId = self::activeRun($id);
        // Entrée « en cours » sans traitement vivant : le processus s'est arrêté avant d'enregistrer l'échange (réponse perdue)
        $turns = array_map(fn ($t) => ($t['status'] ?? null) === 'running' && ! ($runId && ($t['run_id'] ?? null) === $runId)
            ? [...$t, 'status' => 'lost'] : $t, self::turns($c->turns));
        $authors = DB::table('users')->whereIn('id', array_filter(array_column($turns, 'user_id')))->pluck('name', 'id');
        // Coût complet seulement si chaque question enregistrée a son entrée finie (coût compté) et qu'aucune réponse n'est perdue
        $finished = array_filter($turns, fn ($t) => in_array($t['status'] ?? null, ['done', 'error', 'stopped'], true));
        $lost = array_filter($turns, fn ($t) => ($t['status'] ?? null) === 'lost');

        return response()->json([
            'id' => $c->id,
            'title' => $c->title,
            'cost_usd' => (float) $c->cost_usd,
            'cost_all' => ! $lost && count(array_unique(array_column($finished, 'q'))) >= $this->questionCount($messages),
            'run_id' => $runId,
            'exchanges' => $this->exchanges($messages, $turns, $authors->all()),
        ]);
    }

    /**
     * Pose une question. La réponse HTTP part tout de suite (conversation et identifiant du traitement) ;
     * le travail continue après, dans le même processus PHP, et chaque étape est rangée dans le cache.
     * La page interroge run() chaque seconde : aucune requête HTTP ne dure plus de quelques millisecondes.
     * client_id : identifiant de l'envoi, pour qu'un envoi répété (réseau perdu, double clic) ne crée ni une 2e question ni
     * une 2e conversation.
     */
    public function ask(Request $request, StatsAssistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'question' => 'required|string|max:8000',
            'conversation_id' => 'nullable|integer|exists:assistant_conversations,id',
            'client_id' => 'nullable|string|max:64',
        ]);
        $question = trim($data['question']);

        if (! empty($data['client_id'])) {
            $key = 'assistant:client:'.$data['client_id'];
            if (! Cache::add($key, 'pending', self::RUN_TTL)) {
                $sent = Cache::get($key);

                return is_array($sent)
                    ? response()->json($sent)
                    : response()->json(['message' => 'Cette question est déjà en cours d\'envoi.'], 409);
            }
        }

        $runId = (string) Str::uuid();
        if (isset($data['conversation_id'])) {
            $id = (int) $data['conversation_id'];
            // Traitement mort (processus arrêté) : son verrou ne bloque plus la conversation
            if (Cache::get(self::lockKey($id)) && ! self::activeRun($id)) {
                Cache::forget(self::lockKey($id));
            }
            if (! Cache::add(self::lockKey($id), $runId, self::RUN_TTL)) {
                isset($key) && Cache::forget($key);

                return response()->json([
                    'message' => 'Une question est déjà en cours dans cette conversation.',
                    'run_id' => self::activeRun($id),
                ], 409);
            }
        } else {
            $id = DB::table('assistant_conversations')->insertGetId([
                'user_id' => $request->user()?->id,
                'title' => Str::limit(preg_replace('/\s+/', ' ', $question), 120),
                'messages' => '[]',
                'turns' => '[]',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Cache::put(self::lockKey($id), $runId, self::RUN_TTL);
        }

        // L'entrée de la question est posée dès l'envoi : rang de la question dans « messages » (q), texte, auteur, heure ; la
        // conversation remonte en tête de la liste. Une entrée encore « en cours » sans traitement vivant (processus arrêté)
        // devient « lost » : sa question n'est pas dans « messages », elle reste affichée comme réponse interrompue.
        $row = DB::table('assistant_conversations')->where('id', $id)->first(['messages', 'turns']);
        $turns = array_map(fn ($t) => ($t['status'] ?? null) === 'running' ? [...$t, 'status' => 'lost', 'q' => null] : $t, self::turns($row->turns));
        $turns[] = ['q' => $this->questionCount(json_decode($row->messages, true) ?: []), 'run_id' => $runId, 'question' => $question,
            'user_id' => $request->user()?->id, 'started_at' => now()->toIso8601String(), 'status' => 'running'];
        DB::table('assistant_conversations')->where('id', $id)->update(['turns' => json_encode($turns), 'updated_at' => now()]);

        Cache::put(self::runKey($runId), [
            'status' => 'running',
            'conversation_id' => $id,
            'question' => $question,
            'user_name' => $request->user()?->name,
            'events' => [],
            'started_at' => (int) round(microtime(true) * 1000),
            'touched_at' => time(),
        ], self::RUN_TTL);

        $sent = ['conversation_id' => $id, 'run_id' => $runId];
        isset($key) && Cache::put($key, $sent, self::RUN_TTL);

        defer(fn () => $this->execute($assistant, $id, $runId, $question));

        // Longueur explicite : le navigateur a toute la réponse sans attendre la fin du traitement
        $body = json_encode($sent);

        return response()->json($sent)->header('Content-Length', (string) strlen($body));
    }

    /**
     * État d'un traitement : statut et étapes à partir de la n-ième (?after=n). started_at et now (ms, heure du serveur) :
     * la page compte le temps écoulé sur l'horloge du serveur.
     */
    public function run(Request $request, string $runId): JsonResponse
    {
        $run = Cache::get(self::runKey($runId));
        abort_unless($run, 404, 'Traitement introuvable.');

        if (self::isStale($run)) {
            $run['status'] = 'error';
            $run['events'][] = ['type' => 'error', 'message' => self::LOST, 'at' => $run['touched_at'] * 1000];
        }

        $after = max(0, (int) $request->query('after', 0));

        return response()->json([
            'status' => $run['status'],
            'conversation_id' => $run['conversation_id'],
            'question' => $run['question'],
            'user_name' => $run['user_name'] ?? null,
            'started_at' => $run['started_at'] ?? null,
            'now' => (int) round(microtime(true) * 1000),
            'stopping' => Cache::has(self::stopKey($runId)),
            'total' => count($run['events']),
            'events' => array_slice($run['events'], $after),
        ]);
    }

    /**
     * Arrêter : drapeau lu avant chaque appel à Claude et chaque requête. L'étape en cours finit (elle est déjà payée).
     */
    public function stop(string $runId): JsonResponse
    {
        $run = Cache::get(self::runKey($runId));
        abort_unless($run, 404, 'Traitement introuvable.');
        if ($run['status'] === 'running') {
            Cache::put(self::stopKey($runId), true, self::RUN_TTL);
        }

        return response()->json(['ok' => true]);
    }

    private function execute(StatsAssistant $assistant, int $id, string $runId, string $question): void
    {
        ignore_user_abort(true);
        set_time_limit(0);

        $update = function (callable $change) use ($runId) {
            $run = $change(Cache::get(self::runKey($runId)));
            $run['touched_at'] = time();
            Cache::put(self::runKey($runId), $run, self::RUN_TTL);
        };
        $emit = fn (array $event) => $update(function ($run) use ($event) {
            $run['events'][] = [...$event, 'at' => (int) round(microtime(true) * 1000)];

            return $run;
        });

        try {
            $conversation = DB::table('assistant_conversations')->where('id', $id)->first();
            $result = $assistant->ask(json_decode($conversation->messages, true) ?: [], $question, $emit, fn () => Cache::has(self::stopKey($runId)));

            // Échange refermé et coût engagé enregistrés dans tous les cas (réponse, erreur, arrêt)
            $usage = $result['usage'];
            $cost = round(StatsAssistant::cost($usage), 4);
            $turns = self::turns(DB::table('assistant_conversations')->where('id', $id)->value('turns'));
            $last = array_key_last(array_filter($turns, fn ($t) => ($t['run_id'] ?? null) === $runId)) ?? array_key_last($turns);
            if ($last !== null) {
                $turns[$last] = [...$turns[$last], 'finished_at' => now()->toIso8601String(), 'status' => $result['status'],
                    'cost_usd' => $cost, 'model' => $result['model'], 'error' => $result['error'], 'results' => $result['results']];
            }
            DB::table('assistant_conversations')->where('id', $id)->update([
                'messages' => json_encode($result['messages'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                'turns' => json_encode($turns, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                'input_tokens' => DB::raw('input_tokens + '.(int) $usage['input']),
                'cache_read_tokens' => DB::raw('cache_read_tokens + '.(int) $usage['cache_read']),
                'cache_write_tokens' => DB::raw('cache_write_tokens + '.(int) ($usage['cache_write_5m'] + $usage['cache_write_1h'])),
                'output_tokens' => DB::raw('output_tokens + '.(int) $usage['output']),
                'cost_usd' => DB::raw('cost_usd + '.$cost),
                'updated_at' => now(),
            ]);
            $update(fn ($run) => [...$run, 'status' => $result['status'], 'cost_usd' => $cost]);
        } catch (\Throwable $e) {
            report($e);
            $update(function ($run) use ($e) {
                $run['events'][] = ['type' => 'error', 'message' => 'Erreur : '.$e->getMessage(), 'at' => (int) round(microtime(true) * 1000)];

                return [...$run, 'status' => 'error'];
            });
        } finally {
            Cache::forget(self::lockKey($id));
            Cache::forget(self::stopKey($runId));
        }
    }

    /** Traitement en cours dans la conversation (identifiant), ou null : aucun, fini, ou arrêté sur le serveur. */
    private static function activeRun(int $id): ?string
    {
        $runId = Cache::get(self::lockKey($id));
        $run = $runId ? Cache::get(self::runKey($runId)) : null;

        return $run && $run['status'] === 'running' && ! self::isStale($run) ? $runId : null;
    }

    private static function isStale(array $run): bool
    {
        return $run['status'] === 'running' && time() - $run['touched_at'] > self::STALE_AFTER;
    }

    private static function runKey(string $runId): string
    {
        return "assistant:run:{$runId}";
    }

    private static function lockKey(int $conversationId): string
    {
        return "assistant:running:{$conversationId}";
    }

    private static function stopKey(string $runId): string
    {
        return "assistant:stop:{$runId}";
    }

    /** Date de la base (UTC) en ISO 8601 avec fuseau : la page la lit sans ambiguïté et l'écrit en heure de Paris. */
    private static function iso(?string $at): ?string
    {
        return $at ? Carbon::parse($at, 'UTC')->toIso8601String() : null;
    }

    /**
     * Entrées « turns » d'une conversation. Une entrée sans rang « q » (écrite avant le 01/12/2026, après-midi) reçoit son rang
     * dans l'ordre des entrées qui ne sont pas perdues.
     */
    private static function turns(?string $json): array
    {
        $turns = json_decode($json ?? '[]', true) ?: [];
        $rank = 0;
        foreach ($turns as &$t) {
            if (! array_key_exists('q', $t)) {
                $t['q'] = ($t['status'] ?? null) === 'running' ? null : $rank;
            }
            if ($t['q'] !== null) {
                $rank = $t['q'] + 1;
            }
        }

        return $turns;
    }

    /** Texte comparé par la recherche : sans accents ni casse. */
    private static function fold(string $s): string
    {
        return mb_strtolower(Str::ascii(trim($s)));
    }

    private static function stripDate(string $text): string
    {
        return preg_replace('/^\[Nous sommes le [^\]]*\]\s*/u', '', $text);
    }

    private function questionCount(array $messages): int
    {
        $n = 0;
        foreach ($messages as $m) {
            foreach ((array) $m['content'] as $b) {
                $n += $m['role'] === 'user' && ($b['type'] ?? null) === 'text' ? 1 : 0;
            }
        }

        return $n;
    }

    /** Ce qui se lit à l'écran : questions, textes de Claude, objets des requêtes (recherche, plan § 7). */
    private function visibleText(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            foreach ((array) $m['content'] as $b) {
                $type = $b['type'] ?? null;
                if ($type === 'text') {
                    $out[] = $m['role'] === 'user' ? self::stripDate($b['text']) : $b['text'];
                } elseif ($type === 'tool_use') {
                    $out[] = (string) ($b['input']['purpose'] ?? '');
                }
            }
        }

        return $out;
    }

    /**
     * Échange enregistré → échanges à afficher, un par question : auteur et heures (turns), textes intermédiaires de Claude,
     * requêtes avec leur résultat, réponse (textes du dernier message de Claude s'il ne demande plus de requête).
     */
    private function exchanges(array $messages, array $turns, array $authors): array
    {
        $byRank = [];
        foreach ($turns as $t) {
            if (($t['q'] ?? null) !== null) {
                $byRank[$t['q']] = $t;
            }
        }
        $out = [];
        $cur = null;
        $queries = [];
        $push = function () use (&$out, &$cur) {
            if ($cur) {
                $out[] = $cur;
            }
        };
        foreach ($messages as $m) {
            $content = (array) $m['content'];
            if ($m['role'] === 'assistant') {
                $texts = [];
                $hasTool = false;
                foreach ($content as $b) {
                    $type = $b['type'] ?? null;
                    if ($type === 'text' && trim($b['text']) !== '') {
                        $texts[] = $b['text'];
                    } elseif ($type === 'tool_use') {
                        $hasTool = true;
                        $queries[$b['id']] = count($cur['queries']);
                        $cur['queries'][] = ['id' => $b['id'], 'sql' => $b['input']['sql'] ?? '', 'purpose' => $b['input']['purpose'] ?? null, 'result' => null];
                    }
                }
                // Les textes d'un message qui demande encore une requête sont intermédiaires ; ceux du dernier forment la réponse
                // (reclassés si un message suit)
                if ($cur['answer'] !== null) {
                    array_push($cur['texts'], ...$cur['answer']);
                }
                $cur['answer'] = $hasTool ? null : $texts;
                if ($hasTool) {
                    array_push($cur['texts'], ...$texts);
                }

                continue;
            }
            foreach ($content as $b) {
                $type = $b['type'] ?? null;
                if ($type === 'tool_result' && $cur && isset($queries[$b['tool_use_id']])) {
                    $turn = $byRank[count($out)] ?? null;
                    $kept = $turn['results'][$b['tool_use_id']] ?? null;
                    $cur['queries'][$queries[$b['tool_use_id']]]['result'] = $kept ? $this->keptResult($kept) : $this->parseResult($b);
                } elseif ($type === 'text') {
                    $push();
                    $turn = $byRank[count($out)] ?? null;
                    $cur = [
                        'question' => self::stripDate($b['text']),
                        'user_name' => $turn ? ($authors[$turn['user_id'] ?? 0] ?? null) : null,
                        'started_at' => $turn['started_at'] ?? null,
                        'finished_at' => $turn['finished_at'] ?? null,
                        'status' => $turn['status'] ?? null,
                        'error' => $turn['error'] ?? null,
                        'texts' => [],
                        'queries' => [],
                        'answer' => null,
                    ];
                }
            }
        }
        $push();

        // Réponse : un seul texte (les blocs de texte du dernier message) ; rien si la question a échoué ou a été arrêtée
        $out = array_map(function ($e) {
            $answer = $e['answer'] ? implode("\n\n", $e['answer']) : null;
            if (in_array($e['status'], ['error', 'stopped'], true) && $answer !== null) {
                $e['texts'][] = $answer;
                $answer = null;
            }

            return [...$e, 'answer' => $answer];
        }, $out);

        // Réponses perdues (processus arrêté avant d'enregistrer) : la question reste, à sa place dans le temps, avec le message
        // d'interruption et « Reposer la question »
        foreach ($turns as $t) {
            if (($t['status'] ?? null) !== 'lost' || ($t['question'] ?? '') === '') {
                continue;
            }
            $lost = ['question' => $t['question'], 'user_name' => $authors[$t['user_id'] ?? 0] ?? null, 'started_at' => $t['started_at'] ?? null,
                'finished_at' => null, 'status' => 'error', 'error' => ['message' => self::LOST], 'texts' => [], 'queries' => [], 'answer' => null];
            $at = count($out);
            foreach ($out as $i => $e) {
                if ($e['started_at'] && $lost['started_at'] && $e['started_at'] > $lost['started_at']) {
                    $at = $i;
                    break;
                }
            }
            array_splice($out, $at, 0, [$lost]);
        }

        return $out;
    }

    /** Résultat gardé à l'exécution (turns) : celui qu'on a vu en direct, types de colonnes compris. */
    private function keptResult(array $r): array
    {
        return isset($r['error'])
            ? ['error' => $r['error'], 'ms' => $r['ms'] ?? null]
            : ['columns' => $r['columns'], 'utc' => $r['utc'] ?? [], 'rows' => $r['rows'], 'row_count' => $r['row_count'], 'ms' => $r['ms'],
                'truncated' => $r['truncated'], 'cut' => $r['cut'] ?? false, 'kept' => true];
    }

    /** Résultat relu depuis le texte rendu à Claude (échanges antérieurs au 01/12/2026, sans « turns »). */
    private function parseResult(array $block): array
    {
        $text = is_string($block['content']) ? $block['content'] : '';
        if (! empty($block['is_error'])) {
            return ['error' => preg_replace('/^Erreur MySQL : /', '', $text)];
        }
        [$head, $json] = array_pad(explode("\n", $text, 2), 2, '');
        $data = json_decode($json, true);
        preg_match('/^(\d+) ligne\(s\) en (\d+) ms/', $head, $m);

        return [
            'columns' => $data['columns'] ?? [],
            'utc' => [],
            'rows' => $data['rows'] ?? [],
            'row_count' => (int) ($m[1] ?? 0),
            'ms' => (int) ($m[2] ?? 0),
            'truncated' => str_contains($head, 'tronqué'),
            'cut' => false,
            // Résultat illisible (coupé pour Claude) : non gardé
            'kept' => $data !== null,
        ];
    }
}
