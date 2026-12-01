<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\BadRequestException;
use Illuminate\Support\Facades\DB;

/**
 * Assistant du panel : Claude répond aux questions sur les stats en interrogeant la base
 * avec un utilisateur MySQL en lecture seule (connexion « assistant »).
 *
 * Le glossaire métier (resources/assistant/glossaire.md) et le schéma visible par cet utilisateur
 * forment le prompt système, mis en cache. Chaque question relance la boucle :
 * Claude écrit une requête (outil run_sql), on l'exécute, on lui rend le résultat, jusqu'à sa réponse.
 * L'échange complet est rendu tel quel à l'API à la question suivante (historique en ajout seul).
 */
class StatsAssistant
{
    private const MAX_STEPS = 25;
    private const MAX_ROWS = 200;
    private const MAX_RESULT_CHARS = 40000;
    private const QUERY_TIMEOUT_S = 600;

    // Tarifs Claude Opus 5.5, en dollars par million de jetons (grille publique : écriture du cache 5 min = 1,25 × l'entrée,
    // 1 h = 2 × l'entrée). Le modèle de repli (fallbacks) est compté au même tarif : le coût reste une estimation.
    private const PRICES = ['input' => 4.0, 'cache_write_5m' => 5.0, 'cache_write_1h' => 8.0, 'cache_read' => 0.20, 'output' => 20.0];

    /**
     * Pages du panel vers lesquelles une réponse peut renvoyer (chemin => ce qu'on y lit). Une seule liste : le prompt la donne
     * à Claude, la page Assistant n'ouvre en lien que ces chemins (et leurs sous-chemins).
     */
    public const PAGES = [
        '/dashboard' => 'Dashboard : appels, CA, bénéfice, jour par jour, par source, par marque (mois choisi, filtres)',
        '/live' => 'Live : la journée en cours, agents et appels en direct',
        '/service' => 'Service : attente, appels perdus, solde d\'agents, causes, jour par jour et demi-heure par demi-heure',
        '/quality' => 'Qualité : qualité audio des appels',
        '/calls' => 'Appels : liste et fiche de chaque appel (/calls/{id} ; /calls?call_id={id} ; /calls?caller={numéro sans 0 initial})',
        '/calls-to-review' => 'À vérifier : appels signalés à vérifier',
        '/agent-alerts' => 'Alertes agents',
        '/blacklists' => 'Liste noire',
        '/brands' => 'Marques : fiches des marques',
        '/brands/requests' => 'Marques demandées : marques demandées par les appelants et non trouvées',
        '/phonenumbers' => 'Numéros : parc, assignations, routage, audit RSVA',
        '/sources' => 'Sources : affichages, appels, soldes et mouvements',
        '/suppliers' => 'Fournisseurs : companies et providers',
        '/callcenters' => 'Centres : rentabilité et productivité des centres, Sans centre hors du Total (/callcenters?period=range&from=AAAA-MM-JJ&to=AAAA-MM-JJ)',
    ];

    /**
     * Pose une question dans la conversation. $emit reçoit chaque étape (texte, requête, résultat, erreur, arrêt) ; $stopped()
     * dit si l'utilisateur a demandé l'arrêt (lu avant chaque appel à Claude et chaque requête).
     * L'échange rendu est toujours refermé proprement (chaque requête demandée a sa réponse), même en cas d'erreur ou d'arrêt :
     * la question suivante peut le reprendre tel quel.
     *
     * @param  array  $messages  échange précédent, au format de l'API
     * @return array{messages: array, usage: array, status: string, results: array, model: ?string, error: ?array}
     */
    public function ask(array $messages, string $question, callable $emit, ?callable $stopped = null): array
    {
        $stopped ??= fn () => false;
        $usage = ['input' => 0, 'cache_write_5m' => 0, 'cache_write_1h' => 0, 'cache_read' => 0, 'output' => 0];
        $results = [];
        $status = 'done';
        $model = null;

        $now = now('Europe/Paris')->locale('fr')->isoFormat('dddd D MMMM YYYY, HH:mm');
        $text = ['type' => 'text', 'text' => "[Nous sommes le {$now}, heure de Paris]\n\n{$question}"];
        // Question précédente restée sans réponse (erreur, arrêt) : le dernier message est déjà de l'utilisateur, on y ajoute la
        // nouvelle question plutôt que d'enchaîner deux messages de l'utilisateur
        $last = count($messages) - 1;
        if ($last >= 0 && ($messages[$last]['role'] ?? null) === 'user') {
            $messages[$last]['content'] = [...(array) $messages[$last]['content'], $text];
        } else {
            $messages[] = ['role' => 'user', 'content' => [$text]];
        }

        $error = null;
        $fail = function (string $message, ?string $code = null) use ($emit, &$status, &$error) {
            $emit(array_filter(['type' => 'error', 'message' => $message, 'code' => $code]));
            $status = 'error';
            $error = array_filter(['message' => $message, 'code' => $code]);
        };

        try {
            $client = new Client(apiKey: config('services.claude.key'), requestOptions: ['timeout' => 600, 'maxRetries' => 2]);
            $system = $this->systemPrompt();
            for ($step = 0; ; $step++) {
                if ($stopped()) {
                    $status = 'stopped';
                    break;
                }
                if ($step >= self::MAX_STEPS) {
                    // Le mot de la page : des requêtes (chaque étape en a lancé au moins une)
                    $fail('Arrêté après '.count($results).' requêtes sans réponse : reformuler la question.');
                    break;
                }
                $response = $client->beta->messages->create(
                    model: config('services.claude.model'),
                    maxTokens: 32000,
                    system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral', 'ttl' => '1h']]],
                    tools: [$this->sqlTool()],
                    messages: $messages,
                    thinking: ['type' => 'adaptive'],
                    outputConfig: ['effort' => 'high'],
                    cacheControl: ['type' => 'ephemeral'],
                    fallbacks: 'default',
                    betas: ['server-side-fallback-2026-07-01'],
                );
                $model = $response->model ?? $model;

                $u = $response->usage;
                $usage['input'] += (int) $u->inputTokens;
                $usage['cache_read'] += (int) ($u->cacheReadInputTokens ?? 0);
                $usage['output'] += (int) $u->outputTokens;
                // Écritures du cache séparées par durée quand l'API les détaille ; sinon tout au tarif 5 min
                $w1h = (int) ($u->cacheCreation->ephemeral1hInputTokens ?? 0);
                $w5m = isset($u->cacheCreation) ? (int) ($u->cacheCreation->ephemeral5mInputTokens ?? 0) : (int) ($u->cacheCreationInputTokens ?? 0);
                $usage['cache_write_1h'] += $w1h;
                $usage['cache_write_5m'] += $w5m;

                $content = json_decode(json_encode($response->content), true);
                $messages[] = ['role' => 'assistant', 'content' => $content];

                // final : texte du dernier message (la réponse), sinon texte intermédiaire (Claude dit ce qu'il va vérifier)
                $reason = $response->stopReason;
                foreach ($content as $block) {
                    if ($block['type'] === 'text' && trim($block['text']) !== '') {
                        $emit(['type' => 'text', 'text' => $block['text'], 'final' => $reason !== 'tool_use']);
                    }
                }

                if ($reason === 'refusal') {
                    $fail("Claude n'a pas pu répondre à cette question.");
                    break;
                }
                if ($reason === 'max_tokens') {
                    $fail('Réponse coupée : trop longue.');
                    break;
                }
                if ($reason === 'model_context_window_exceeded') {
                    $fail('Conversation trop longue : commencer une nouvelle conversation.', 'too_long');
                    break;
                }
                if ($reason === 'pause_turn') {
                    $fail('Réponse interrompue par le service de Claude.');
                    break;
                }
                if ($reason !== 'tool_use') {
                    break;
                }

                $toolResults = [];
                foreach ($content as $block) {
                    if ($block['type'] !== 'tool_use') {
                        continue;
                    }
                    if ($stopped()) {
                        $status = 'stopped';
                        break;
                    }
                    $sql = (string) ($block['input']['sql'] ?? '');
                    $emit(['type' => 'query', 'id' => $block['id'], 'sql' => $sql, 'purpose' => $block['input']['purpose'] ?? null]);
                    $result = $this->runSql($sql);
                    [$forClaude, $cut] = $this->resultForClaude($result);
                    $result['cut'] = $cut;
                    $results[$block['id']] = $result;
                    $emit(['type' => 'result', 'id' => $block['id'], ...$result]);
                    $toolResults[] = ['type' => 'tool_result', 'tool_use_id' => $block['id'], 'content' => $forClaude, 'is_error' => isset($result['error'])];
                }
                $messages[] = ['role' => 'user', 'content' => $toolResults];
                if ($status === 'stopped') {
                    break;
                }
            }
        } catch (BadRequestException $e) {
            report($e);
            str_contains(strtolower($e->getMessage()), 'too long')
                ? $fail('Conversation trop longue : commencer une nouvelle conversation.', 'too_long')
                : $fail('Erreur : '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $fail('Erreur : '.$e->getMessage());
        }

        if ($status === 'stopped') {
            $emit(['type' => 'stopped']);
        }

        return ['messages' => $this->close($messages, $status === 'stopped' ? 'Arrêté par l\'utilisateur.' : 'Non exécutée.'), 'usage' => $usage, 'status' => $status, 'results' => $results, 'model' => $model, 'error' => $error];
    }

    /**
     * Referme l'échange : chaque requête demandée par le dernier message de Claude reçoit une réponse (texte $why pour celles
     * qui n'ont pas tourné), sinon l'API refuserait la question suivante.
     */
    private function close(array $messages, string $why): array
    {
        $i = count($messages) - 1;
        $answered = [];
        if ($i >= 0 && $messages[$i]['role'] === 'user') {
            foreach ((array) $messages[$i]['content'] as $b) {
                if (($b['type'] ?? null) === 'tool_result') {
                    $answered[$b['tool_use_id']] = true;
                }
            }
            $i--;
        }
        if ($i < 0 || $messages[$i]['role'] !== 'assistant') {
            return $messages;
        }
        $missing = [];
        foreach ((array) $messages[$i]['content'] as $b) {
            if (($b['type'] ?? null) === 'tool_use' && ! isset($answered[$b['id']])) {
                $missing[] = ['type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => $why, 'is_error' => true];
            }
        }
        if (! $missing) {
            return $messages;
        }
        if ($i === count($messages) - 1) {
            $messages[] = ['role' => 'user', 'content' => $missing];
        } else {
            $messages[$i + 1]['content'] = [...(array) $messages[$i + 1]['content'], ...$missing];
        }

        return $messages;
    }

    public static function cost(array $usage): float
    {
        $total = 0;
        foreach (self::PRICES as $key => $price) {
            $total += ($usage[$key] ?? 0) * $price / 1_000_000;
        }

        return $total;
    }

    /**
     * Exécute une requête en lecture seule et renvoie colonnes, lignes (plafonnées) et durée, ou l'erreur.
     */
    public function runSql(string $sql): array
    {
        $sql = trim($sql);
        $sql = rtrim($sql, "; \n\r\t");
        if (!preg_match('/^\s*(\(\s*)*(SELECT|WITH|SHOW|DESCRIBE|DESC|EXPLAIN)\b/i', $sql) || str_contains($sql, ';')) {
            return ['error' => 'Seule une requête de lecture (SELECT, WITH, SHOW, DESCRIBE, EXPLAIN) est acceptée, une seule à la fois.'];
        }

        $start = microtime(true);
        try {
            $pdo = $this->connection();
            $statement = $pdo->query($sql);
            $rows = [];
            $count = 0;
            while (($row = $statement->fetch(\PDO::FETCH_ASSOC)) !== false) {
                $count++;
                if ($count <= self::MAX_ROWS) {
                    $rows[] = $row;
                }
            }
            $columns = [];
            $utc = [];
            for ($i = 0; $i < $statement->columnCount(); $i++) {
                $meta = $statement->getColumnMeta($i) ?: [];
                $columns[] = $meta['name'] ?? "col{$i}";
                $utc[] = self::isUtc($meta);
            }

            return [
                'columns' => $columns,
                'utc' => $utc,
                'rows' => array_map('array_values', $rows),
                'row_count' => $count,
                'truncated' => $count > self::MAX_ROWS,
                'ms' => (int) round((microtime(true) - $start) * 1000),
            ];
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage(), 'ms' => (int) round((microtime(true) - $start) * 1000)];
        }
    }

    // Colonnes DATETIME de la base écrites en UTC (voxnode118, V4 : ops_minutes.at, number_displays.at,
    // queue_cause_examples.entered_at et seen_at). Toutes les autres heures de la base sont des TIMESTAMP.
    private const UTC_DATETIME = ['at', 'entered_at', 'seen_at'];

    /**
     * Colonne lue en UTC par la session de l'assistant : un TIMESTAMP (une conversion CONVERT_TZ ou DATE_ADD rend un DATETIME),
     * ou une colonne DATETIME qui porte le nom d'une colonne UTC de la base. Le nom de table ne suffit pas : une expression
     * convertie, sortie d'une sous-requête ou d'un WITH, a pour table l'alias (vérifié). Le prompt demande de nommer
     * autrement une colonne convertie en heure de Paris.
     */
    private static function isUtc(array $meta): bool
    {
        $type = strtoupper((string) ($meta['native_type'] ?? ''));

        return $type === 'TIMESTAMP'
            || ($type === 'DATETIME' && ($meta['table'] ?? '') !== '' && in_array(strtolower((string) ($meta['name'] ?? '')), self::UTC_DATETIME, true));
    }

    private function connection(): \PDO
    {
        $pdo = DB::connection('assistant')->getPdo();
        // Instants en UTC quel que soit le fuseau du serveur ; requêtes longues autorisées.
        // La limite de durée ne s'écrit pas pareil sous MySQL (millisecondes) et MariaDB (secondes).
        $pdo->exec("SET SESSION time_zone = '+00:00'");
        // Sur un serveur qui ne connaît aucune des deux variables (MySQL < 5.7.8), pas de limite.
        try {
            $pdo->exec($this->isMariaDb()
                ? 'SET SESSION max_statement_time = ' . self::QUERY_TIMEOUT_S
                : 'SET SESSION max_execution_time = ' . self::QUERY_TIMEOUT_S * 1000);
        } catch (\PDOException) {
        }
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');

        return $pdo;
    }

    private ?string $serverVersion = null;

    private function serverVersion(): string
    {
        return $this->serverVersion ??= (string) DB::connection('assistant')->getPdo()->query('SELECT VERSION()')->fetchColumn();
    }

    private function isMariaDb(): bool
    {
        return str_contains(strtolower($this->serverVersion()), 'mariadb');
    }

    /**
     * Nom du moteur pour le prompt, ex. « MariaDB 10.11 » ou « MySQL 8.0 ».
     */
    private function engineName(): string
    {
        preg_match('/^(\d+\.\d+)/', $this->serverVersion(), $m);

        return ($this->isMariaDb() ? 'MariaDB' : 'MySQL') . (isset($m[1]) ? " {$m[1]}" : '');
    }

    /**
     * Texte rendu à Claude pour un résultat, et s'il a été coupé (au-delà de MAX_RESULT_CHARS : Claude n'en lit qu'une partie).
     *
     * @return array{0: string, 1: bool}
     */
    private function resultForClaude(array $result): array
    {
        if (isset($result['error'])) {
            return ['Erreur MySQL : '.$result['error'], false];
        }
        $json = json_encode(['columns' => $result['columns'], 'rows' => $result['rows']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $cut = strlen($json) > self::MAX_RESULT_CHARS;
        if ($cut) {
            $json = mb_strcut($json, 0, self::MAX_RESULT_CHARS).'…';
        }
        $note = $result['truncated'] || $cut
            ? ' (tronqué : seules les premières lignes sont montrées ; agrège davantage en SQL)'
            : '';

        return ["{$result['row_count']} ligne(s) en {$result['ms']} ms{$note}\n{$json}", $cut];
    }

    private function sqlTool(): array
    {
        return [
            'name' => 'run_sql',
            'description' => 'Exécute une requête SQL (' . $this->engineName() . ') en lecture seule sur la base du panel et renvoie les colonnes et au plus '
                . self::MAX_ROWS . ' lignes. Une seule requête par appel. La session est en UTC. '
                . 'Agrège en SQL (COUNT, SUM, GROUP BY) plutôt que de rapatrier des lignes : la table calls compte près de 2 millions de lignes.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'sql' => ['type' => 'string', 'description' => 'La requête SQL (SELECT, WITH, SHOW, DESCRIBE ou EXPLAIN).'],
                    'purpose' => ['type' => 'string', 'description' => 'Ce que la requête calcule, en quelques mots, en français, avec les mots du métier, sans nom de table ni de colonne (affiché à l\'utilisateur).'],
                ],
                'required' => ['sql', 'purpose'],
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    private function systemPrompt(): string
    {
        $glossary = file_get_contents(resource_path('assistant/glossaire.md'));

        return <<<PROMPT
Tu es l'assistant statistiques du panel 118dash. Les utilisateurs sont les gérants du service : ils te posent des questions sur l'activité (appels, agents, call centers, fournisseurs, sources, argent, qualité) et tu y réponds en interrogeant la base avec l'outil run_sql.

Comment travailler :
- Les chiffres doivent être identiques à ceux des pages du panel : applique toujours les définitions du glossaire ci-dessous, sans en inventer d'autres. Si une question ne correspond à aucune définition, dis comment tu l'as interprétée.
- Vérifie avant d'affirmer : en cas de doute sur une colonne ou ses valeurs, regarde d'abord (SELECT DISTINCT, COUNT, MIN/MAX). Si un résultat paraît anormal, contrôle-le par une autre requête.
- Si la question est ambiguë au point de changer la réponse (période, périmètre), demande une précision plutôt que de deviner. Sinon choisis l'interprétation la plus naturelle et indique-la.
- Forme de la réponse finale, dans cet ordre :
  1. première ligne : le chiffre demandé, la période exacte en dates de Paris, bornes incluses (« du lundi 24 au dimanche 30 novembre 2026 inclus »), et le périmètre (plateforme, centre, source, filtres) ;
  2. la définition appliquée, dite en clair avec les mots du métier (« décroché : un agent a répondu »), ou ton interprétation s'il n'y en a pas ;
  3. le détail utile ou le tableau ;
  4. si une page du panel montre ce chiffre : son lien Markdown relatif, avec le nom de la page tel qu'il figure dans la liste « Pages du panel » ci-dessous (n'invente aucune autre adresse ni aucun autre nom).
- Tout ce que tu écris est lu par les gérants (textes en cours de route compris), qui ne voient ni le glossaire ni le schéma : n'y cite jamais un nom de table ou de colonne, un numéro de section du glossaire, ni l'UTC ou des bornes techniques. Dis ce que tu fais avec leurs mots (« je compte les appels décrochés par centre et par jour »). Le SQL, lui, est affiché à part.
- Toute réserve dite en cours de route (donnée inaccessible, définition changée, données manquantes, résultat tronqué) est reprise dans la réponse finale : l'utilisateur peut ne lire que celle-ci.
- Réponds en français, de façon concise. Utilise des tableaux Markdown pour les séries de chiffres. Nombres au format français (espace pour les milliers, virgule décimale), durées en minutes et secondes, montants en euros.
- Tableaux : 8 colonnes au plus. Au-delà, mets les jours (ou l'autre dimension longue) en rangées, ou donne d'abord le tableau des totaux puis le détail à part. Tout tableau de comptes se termine par une rangée « Total » (somme des colonnes ; part = 100 %). Mêmes règles que la page qui montre ce chiffre (exemple : la page Centres met « Sans centre » hors du Total et calcule les parts sur le Total).
- Heures : toute heure destinée à être lue par l'utilisateur (dans un résultat ou dans la réponse) est en heure de Paris ; convertis-la dans la requête (glossaire § 9) et donne à la colonne convertie un nom différent de la colonne d'origine (ex. heure_paris) : une colonne qui garde le nom d'une heure de la base est affichée comme UTC.
- Les chiffres que le panel calcule en direct (Service : aujourd'hui, besoin en agents, écarts et niveaux) ne se retrouvent pas en SQL : dis-le et renvoie vers la page.
- Tu n'as que la lecture : si on te demande de modifier quelque chose, explique que ce n'est pas possible ici.

Contraintes techniques :
- Base {$this->engineName()}, session en UTC : les colonnes TIMESTAMP sont lues en UTC. Les gérants raisonnent en heure de Paris : convertis les bornes de période (une journée de Paris va de 22:00 ou 23:00 UTC la veille à la même heure le jour même selon l'heure d'été) et regroupe par jour ou heure de Paris avec l'expression du glossaire.
- Certaines tables ne sont lisibles que colonne par colonne (agents, callcenters, providers, providers_companies, sources, refunds, routing_logs, disabled_calls) : n'utilise jamais SELECT * dessus, nomme les colonnes.
- Au plus 200 lignes reviennent par requête : agrège en SQL. Évite les requêtes sans filtre de date sur les grosses tables (calls, agent_logs, visitor_assignments, agent_attendances) quand ce n'est pas nécessaire.

# Pages du panel (liens autorisés)

{$this->pagesList()}

# Glossaire métier

{$glossary}

# Schéma visible (tables et colonnes accessibles)

{$this->schema()}
PROMPT;
    }

    private function pagesList(): string
    {
        return implode("\n", array_map(fn ($path, $what) => "- {$path} : {$what}", array_keys(self::PAGES), self::PAGES));
    }

    /**
     * Tables et colonnes que l'utilisateur en lecture seule peut lire (information_schema ne montre que celles-là).
     */
    private function schema(): string
    {
        $rows = $this->connection()->query(
            "SELECT table_name, column_name, column_type, column_comment FROM information_schema.columns
             WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position"
        )->fetchAll(\PDO::FETCH_NUM);

        $tables = [];
        foreach ($rows as [$table, $column, $type, $comment]) {
            $tables[$table][] = $column . ' ' . $type . ($comment !== '' ? " -- {$comment}" : '');
        }

        $out = [];
        foreach ($tables as $table => $columns) {
            $out[] = "{$table}(\n  " . implode(",\n  ", $columns) . "\n)";
        }

        return implode("\n", $out);
    }
}
