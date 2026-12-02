<?php

namespace App\Support;

use App\Models\Call;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cas d'un appel à vérifier (plan docs/refonte/a-verifier/plan.md) : une seule définition pour la liste d'À vérifier
 * (CallReviewController) et la fiche d'un appel (CallController::detail, section « Cas » de CallSheet).
 * Cas de comportement (ce que l'agent a fait, à juger) :
 *   reported  signalé par l'agent (motif)
 *   hangup    raccroché par l'agent (motif obligatoire) ; même définition dans Alertes agents (AgentAlertController)
 *   blacklist appelant sur liste noire
 *   against   transféré à la marque au 1er appel, Backup conseillé (calls.transfer_against_advice, voxnode118 R3)
 *   recall    rappel sous 48 h transféré à la marque (calls.transfer_recall_to_brand, voxnode118 R3) ; les deux cas sont
 *             exclusifs et valent 0 sur Backup, une marque non transférable ou le 118 500
 * Audio (technique, rien n'est reproché à l'agent) : score < 3,6 ; médiocre de 3,1 à 3,5, dégradé sous 3,1.
 */
class CallCases
{
    public const BEHAVIOUR = ['reported', 'hangup', 'blacklist', 'against', 'recall'];

    public const CASES = [...self::BEHAVIOUR, 'audio'];

    // Cas portés par une colonne que voxnode118 ajoute : absents tant que sa migration n'est pas passée
    public const OPTIONAL_COLUMNS = ['against' => 'transfer_against_advice', 'recall' => 'transfer_recall_to_brand'];

    // Premier jour où chaque cas est enregistré (jour de Paris) : avant, une comparaison mesurerait l'arrivée de la mesure,
    // pas les appels. Audio : premier appel noté (01/10 01:23) ; against / recall : colonnes de voxnode118 (R3, plan.md)
    public const RECORDED_SINCE = ['audio' => '2026-10-01', 'against' => '2026-11-09', 'recall' => '2026-11-07'];

    public const AUDIO_BAD = 3.6;

    public const AUDIO_DEGRADED = 3.1;

    private const TZ = 'Europe/Paris';

    /** Condition SQL d'un cas, sur la table calls. */
    public static function condition(string $case): string
    {
        return match ($case) {
            'reported' => 'calls.phone_reported_by_agent = 1',
            'hangup' => 'calls.phone_agent_hangup = 1',
            'blacklist' => 'calls.blacklist_id IS NOT NULL',
            'against' => 'calls.transfer_against_advice = 1',
            'recall' => 'calls.transfer_recall_to_brand = 1',
            'audio' => 'calls.audio_quality < '.self::AUDIO_BAD,
        };
    }

    /** Au moins un des cas ; aucun cas = aucun appel. */
    public static function any(array $cases): string
    {
        return $cases ? '('.implode(' OR ', array_map(fn ($c) => self::condition($c), $cases)).')' : '0 = 1';
    }

    /** Cas proposés : tous, sauf ceux dont la colonne (ajoutée par voxnode118) n'existe pas encore ; vérifié une fois par heure. */
    public static function available(): array
    {
        return array_values(array_filter(self::CASES, fn ($c) => !isset(self::OPTIONAL_COLUMNS[$c])
            || Cache::remember('calls:has-'.self::OPTIONAL_COLUMNS[$c], 3600, fn () => Schema::hasColumn('calls', self::OPTIONAL_COLUMNS[$c]))));
    }

    /** Colonnes de calls (et blacklist.note) que lit list() ; la requête joint blacklist sur calls.blacklist_id. */
    public static function columns(array $available): array
    {
        return [
            'calls.brand_phonenumber', 'calls.audio_quality',
            'calls.phone_reported_by_agent', 'calls.phone_reported_by_agent_reason', 'calls.phone_agent_hangup', 'calls.phone_agent_hangup_reason',
            'calls.blacklist_id', 'blacklist.note as blacklist_note',
            ...collect(self::OPTIONAL_COLUMNS)->only($available)->map(fn ($column) => "calls.{$column}")->values()->all(),
        ];
    }

    /**
     * Cas d'un appel, dans l'ordre du métier (comportement, puis audio) : [{ key, detail? (motif), toInternal? (against),
     * mos? (audio) }]. $r : une rangée lue avec columns().
     */
    public static function list(object $r, array $available): array
    {
        $backup = self::backupNumber();

        return array_values(array_filter([
            $r->phone_reported_by_agent ? ['key' => 'reported', 'detail' => $r->phone_reported_by_agent_reason] : null,
            $r->phone_agent_hangup ? ['key' => 'hangup', 'detail' => $r->phone_agent_hangup_reason] : null,
            $r->blacklist_id ? ['key' => 'blacklist', 'detail' => $r->blacklist_note] : null,
            // Renvoyé au service interne quand la marque n'était pas joignable par notre serveur (numéro de BACKUP)
            in_array('against', $available, true) && $r->transfer_against_advice
                ? ['key' => 'against', 'toInternal' => $backup !== null && str_ends_with((string) $r->brand_phonenumber, $backup)]
                : null,
            in_array('recall', $available, true) && $r->transfer_recall_to_brand ? ['key' => 'recall'] : null,
            $r->audio_quality !== null && $r->audio_quality < self::AUDIO_BAD ? ['key' => 'audio', 'mos' => (float) $r->audio_quality] : null,
        ]));
    }

    /**
     * Section « Cas » de la fiche d'un appel : ses cas et leurs faits propres. null quand l'appel n'a aucun cas.
     *   cases     list()
     *   previous  rappel : l'appel précédent de cet appelant pour la même marque, dans les 48 h ({ id, at, agent, record_agent,
     *             record_transfer }), null si aucun
     *   agentDay  la journée de l'agent (jour de Paris) : chaque cas, décrochés, mesurés et score moyen (hors appels de test)
     */
    public static function forCall(int $id): ?array
    {
        $available = self::available();
        $r = DB::table('calls')->leftJoin('blacklist', 'blacklist.id', '=', 'calls.blacklist_id')->where('calls.id', $id)
            ->first(['calls.called_at', 'calls.caller', 'calls.brand_name', 'calls.agent_name', ...self::columns($available)]);
        $cases = $r ? self::list($r, $available) : [];
        if (!$cases) {
            return null;
        }
        $at = CarbonImmutable::parse($r->called_at, 'UTC');

        $previous = null;
        if (collect($cases)->contains('key', 'recall') && $r->caller && $r->brand_name) {
            $p = Call::excludeTests(DB::table('calls'))->where('calls.caller', $r->caller)->where('calls.brand_name', $r->brand_name)
                ->where('calls.called_at', '<', $at)->where('calls.called_at', '>=', $at->subHours(48))
                ->orderByDesc('calls.called_at')->first(['calls.id', 'calls.called_at', 'calls.agent_name', 'calls.record_agent', 'calls.record_transfer']);
            $previous = $p ? [
                'id' => $p->id, 'at' => Carbon::parse($p->called_at, 'UTC')->toIso8601String(), 'agent' => $p->agent_name,
                'record_agent' => $p->record_agent ?: null, 'record_transfer' => $p->record_transfer ?: null,
            ] : null;
        }

        $agentDay = null;
        if ($r->agent_name) {
            $day = $at->setTimezone(self::TZ)->startOfDay();
            $s = Call::excludeTests(DB::table('calls'))->where('agent_name', $r->agent_name)
                ->where('called_at', '>=', $day->utc())->where('called_at', '<', $day->addDay()->utc())
                ->selectRaw(implode(', ', [
                    ...array_map(fn ($c) => 'SUM(CASE WHEN '.self::condition($c)." THEN 1 ELSE 0 END) AS `{$c}`", $available),
                    'SUM(CASE WHEN calls.phone_answered_at IS NOT NULL THEN 1 ELSE 0 END) AS answered',
                    'COUNT(calls.audio_quality) AS measured', 'AVG(calls.audio_quality) AS mos',
                ]))->first();
            $agentDay = collect($s)->map(fn ($v, $k) => $k === 'mos' ? ($v === null ? null : round((float) $v, 2)) : (int) $v)->all()
                + ['date' => $day->format('Y-m-d')];
        }

        return ['cases' => $cases, 'previous' => $previous, 'agentDay' => $agentDay];
    }

    /** Numéro de la marque BACKUP, sans indicatif, pour reconnaître un transfert vers elle (fin du numéro). */
    private static function backupNumber(): ?string
    {
        static $n = false;
        if ($n === false) {
            $number = DB::table('brands')->where('name', 'BACKUP')->value('phonenumber');
            $n = $number ? substr(preg_replace('/\D/', '', $number), -9) : null;
        }

        return $n;
    }
}
