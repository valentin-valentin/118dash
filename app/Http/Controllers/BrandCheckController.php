<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Support\BrandName;
use App\Support\BrandPhone;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Vérifier les transferts (page Marques) : marques dont les transferts durent anormalement peu,
 * signe d'un numéro qui ne marche plus (non attribué, fermé, répondeur).
 *
 * Une seule mesure : la médiane de la durée réelle des transferts de la marque sur 7 ou 30 jours (au moins N mesurés, 3 par défaut).
 * Seules les marques sous le seuil choisi (60 s par défaut) sont affichées, la plus basse en premier.
 * Une marque vérifiée (brands.transfer_checked_at) est dans « Vérifiées » quels que soient ses chiffres ; elle revient
 * « À vérifier » si ses transferts postérieurs à la vérification (au moins N mesurés) ont encore une médiane sous le seuil.
 * Fiche d'un transfert : même règle que la page Marques (BrandTransfers : clé de nom, fiches jumelles par numéro) ; sans
 * nom de marque, la fiche dont c'est le seul numéro.
 *
 * Durée réelle d'un transfert (calls.transfer_real_duration) :
 *   - Voxnode : duration_transfer comprend une attente avant la mise en relation ; la vraie durée est celle de
 *     l'enregistrement record_transfer, un mp3 à débit constant de 32 kbit/s : durée = Content-Length × 8 / 32000.
 *     Mesurée par une requête HEAD, à l'ouverture de la page, pour les transferts de la période pas encore mesurés.
 *     Pas d'enregistrement (adresse vide, ou fichier absent : 403/404, écrit 0) = durée inconnue : ni mesuré ni dans la
 *     médiane, compté à part (« sans enregistrement ») ; sur 90 jours, aucun enregistrement Voxnode lu ne dure de 1 à 5 s
 *     et la durée brute de ces transferts va jusqu'à 3 min : un 0 s ne prouve pas un numéro mort (questions V1, V2).
 *     65535 = fichier présent mais taille inconnue (ignoré, pas remesuré).
 *   - Notre serveur : duration_transfer, qui part du décroché de la marque.
 * Un transfert vers le numéro du Backup (service interne, BrandPhone::BACKUP_TAIL) n'est pas arrivé à la marque : exclu.
 * Jours en heure de Paris. Page : TransferCheck.vue (plan docs/refonte/verifier-transferts/plan.md).
 */
class BrandCheckController extends Controller
{
    private const TZ = 'Europe/Paris';

    private const UNREADABLE = 65535;

    private const MP3_BYTES_PER_SECOND = 32000 / 8;

    // Nombre minimal de transferts mesurés pour qu'une marque soit listée (réglable sur la page)
    private const MIN_MEASURED = 3;

    private const LAST_TRANSFERS = 10;

    // Les plus longs de la période en plus des derniers : ce que donne le numéro quand il marche
    private const LONGEST_TRANSFERS = 5;

    private const MEASURE_BATCH = 300;

    public function index(): Response
    {
        return Inertia::render('TransferCheck');
    }

    /**
     * Transferts Voxnode de la période (Paris) : appels transférés vers une marque, hors service interne.
     */
    private function transfers(\Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to)
    {
        return Call::excludeTests(DB::table('calls'))
            ->where('called_at', '>=', $from->copy()->utc())
            ->where('called_at', '<=', $to->copy()->utc())
            ->where('duration_transfer', '>', 0)
            ->where('brand_phonenumber', '!=', '')
            ->whereRaw('RIGHT(brand_phonenumber, 9) <> ?', [BrandPhone::BACKUP_TAIL]);
    }

    private function period(Request $request): array
    {
        $days = (int) ($request->validate(['days' => 'nullable|integer|in:7,30,90'])['days'] ?? 30);
        $to = now(self::TZ)->endOfDay();

        return [$to->copy()->subDays($days - 1)->startOfDay(), $to, $days];
    }

    /**
     * Mesure un lot de transferts Voxnode pas encore mesurés (HEAD sur l'enregistrement) ; la page rappelle
     * cette route jusqu'à ce qu'il n'en reste plus.
     */
    public function measure(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        $pending = fn () => $this->transfers($from, $to)
            ->where(fn ($q) => $q->whereNull('platform')->orWhere('platform', '!=', 'selfhosted'))
            ->whereNull('transfer_real_duration')
            ->where('record_transfer', '!=', '');

        // Premier appel de la page : seulement le nombre à mesurer, pour afficher la progression tout de suite
        if ($request->boolean('count_only')) {
            return response()->json(['measured' => 0, 'remaining' => $pending()->count()]);
        }

        $batch = $pending()->limit(self::MEASURE_BATCH)->pluck('record_transfer', 'id');
        $sizes = [];
        if ($batch->isNotEmpty()) {
            foreach ($batch->chunk(150, true) as $chunk) {
                $responses = Http::pool(fn (Pool $pool) => $chunk->map(fn ($url, $id) => $pool->as((string) $id)->timeout(10)->head($url))->all());
                foreach ($responses as $id => $response) {
                    if ($response instanceof Throwable || $response->serverError()) {
                        continue; // erreur passagère (délai, serveur) : remesuré à la prochaine ouverture
                    }
                    if (in_array($response->status(), [403, 404], true)) {
                        $sizes[$id] = 0; // fichier jamais créé : aucun son de mise en relation
                    } elseif ($response->successful() && $response->hasHeader('Content-Length')) {
                        $sizes[$id] = min(self::UNREADABLE - 1, (int) round((int) $response->header('Content-Length') / self::MP3_BYTES_PER_SECOND));
                    } else {
                        $sizes[$id] = self::UNREADABLE;
                    }
                }
            }
            foreach ($sizes as $id => $seconds) {
                DB::table('calls')->where('id', $id)->update(['transfer_real_duration' => $seconds]);
            }
        }

        // Nombre réellement écrit : 0 quand tout le lot a échoué (stockage en panne), la page s'arrête alors
        return response()->json(['measured' => count($sizes), 'remaining' => $pending()->count()]);
    }

    /**
     * Marques dont la médiane de durée réelle est sous le seuil.
     */
    public function data(Request $request): JsonResponse
    {
        [$from, $to, $days] = $this->period($request);
        $params = $request->validate([
            'threshold' => 'nullable|integer|min:1|max:3600',
            'min' => 'nullable|integer|min:1|max:100',
            'hangup' => 'nullable|in:caller,callee,undefined',
        ]);
        $threshold = (int) ($params['threshold'] ?? 60);
        $minMeasured = (int) ($params['min'] ?? self::MIN_MEASURED);

        // Fiche de la marque d'un transfert, règle de la page Marques (BrandTransfers) : clé de nom (« FNAC » → « Fnac ») ;
        // plusieurs fiches sous la même clé (jumelles) : celle du numéro composé. Sans nom : la seule fiche de ce numéro.
        $known = DB::table('brands')->get(['id', 'name', 'phonenumber', 'transfer_checked_at', 'can_transfer'])->keyBy('id');
        $byKey = $known->groupBy(fn ($b) => BrandName::key($b->name));
        $byNumber = $known->filter(fn ($b) => BrandPhone::normalize($b->phonenumber))->groupBy(fn ($b) => BrandPhone::normalize($b->phonenumber))
            ->filter(fn ($g) => $g->count() === 1)->map->first();
        $brandOf = function ($r) use ($byKey, $byNumber) {
            $norm = BrandPhone::normalize($r->brand_phonenumber);
            $key = BrandName::key($r->brand_name);
            if ($key === '') {
                return $norm ? ($byNumber[$norm] ?? null) : null;
            }
            $same = $byKey[$key] ?? collect();
            if ($same->count() > 1) {
                $same = $norm ? $same->filter(fn ($b) => BrandPhone::normalize($b->phonenumber) === $norm) : collect();
            }

            return $same->count() === 1 ? $same->first() : null;
        };

        $rows = $this->transfers($from, $to)
            ->when($params['hangup'] ?? null, fn ($q, $hangup) => $q->where('who_hangup', $hangup))
            ->selectRaw('id, called_at, UNIX_TIMESTAMP(called_at) AS ts, caller, agent_name, duration_agent, who_hangup, duration_transfer, transfer_real_duration, platform, record_transfer, brand_name, brand_phonenumber')
            ->orderByDesc('called_at')
            ->get();

        $brands = [];
        foreach ($rows as $r) {
            $real = $this->realDuration($r);
            $noRecord = $real === null && $this->noRecord($r);
            if ($real === null && !$noRecord) {
                continue; // pas encore mesuré, ou illisible
            }
            // Une ligne par fiche de marque (tous ses numéros), sinon par nom + numéro composé
            $brand = $brandOf($r);
            $key = $brand ? "id:{$brand->id}" : $r->brand_name . '|' . $this->lastDigits($r->brand_phonenumber);
            $checkedAt = $brand->transfer_checked_at ?? null;
            $brands[$key] ??= [
                'name' => $brand->name ?? $r->brand_name,
                'phonenumber' => $brand->phonenumber ?? $r->brand_phonenumber,
                'brand_id' => $brand->id ?? null,
                'can_transfer' => $brand ? (bool) $brand->can_transfer : null,
                'checked_at' => $checkedAt,
                'durations' => [],
                'durations_after_check' => [],
                'no_record' => 0,
                'last' => [],
                'longest' => [],
                'last_at' => $this->iso($r->called_at),
            ];
            if ($noRecord) {
                $brands[$key]['no_record']++;
            } else {
                $brands[$key]['durations'][] = $real;
                if ($checkedAt && $r->ts > strtotime($checkedAt . ' UTC')) {
                    $brands[$key]['durations_after_check'][] = $real;
                }
            }
            $transfer = fn () => [
                'id' => $r->id,
                'called_at' => $this->iso($r->called_at),
                'seconds' => $real, // null : pas d'enregistrement (Voxnode), rien à écouter
                'record_transfer' => $noRecord ? null : ($r->record_transfer ?: null),
                'caller' => $r->caller,
                'agent_name' => $r->agent_name,
                'duration_agent' => (int) $r->duration_agent,
                'platform' => $r->platform === 'selfhosted' ? 'selfhosted' : 'voxnode',
                'who_hangup' => $r->who_hangup ?: null,
                'dialed' => $r->brand_phonenumber,
            ];
            if (count($brands[$key]['last']) < self::LAST_TRANSFERS) {
                $brands[$key]['last'][] = $transfer();
            } elseif ($real && (count($brands[$key]['longest']) < self::LONGEST_TRANSFERS || $real > end($brands[$key]['longest'])['seconds'])) {
                // Les plus longs hors des derniers (déjà affichés), du plus long au plus court
                $brands[$key]['longest'][] = $transfer();
                usort($brands[$key]['longest'], fn ($x, $y) => $y['seconds'] <=> $x['seconds']);
                $brands[$key]['longest'] = array_slice($brands[$key]['longest'], 0, self::LONGEST_TRANSFERS);
            }
        }

        // Fiches vérifiées sans transfert sur la période : dans « Vérifiées » quand même (chiffres « — »)
        foreach ($known as $b) {
            if ($b->transfer_checked_at && !isset($brands["id:{$b->id}"])) {
                $brands["id:{$b->id}"] = ['name' => $b->name, 'phonenumber' => $b->phonenumber, 'brand_id' => $b->id, 'can_transfer' => (bool) $b->can_transfer, 'checked_at' => $b->transfer_checked_at,
                    'durations' => [], 'durations_after_check' => [], 'no_record' => 0, 'last' => [], 'longest' => [], 'last_at' => null];
            }
        }

        // Vérifiée : dans « Vérifiées » quels que soient ses chiffres. Elle revient « À vérifier » seulement si ses transferts
        // postérieurs à la vérification (au moins N mesurés) ont encore une médiane sous le seuil.
        $result = [];
        foreach ($brands as $key => $b) {
            $median = $this->median($b['durations']);
            $after = $b['durations_after_check'];
            $afterMedian = $this->median($after);
            $stillShort = count($after) >= $minMeasured && $afterMedian < $threshold;
            $verified = $b['checked_at'] !== null && !$stillShort;
            if (!$verified && (count($b['durations']) < $minMeasured || $median >= $threshold)) {
                continue;
            }
            $result[] = [
                'key' => $key,
                'name' => $b['name'],
                'phonenumber' => $b['phonenumber'],
                'median' => $median,
                'measured' => count($b['durations']),
                'no_record' => $b['no_record'],
                // Plus longue durée de la période (le numéro marche-t-il parfois ?) et date du transfert le plus récent
                'max' => $b['durations'] ? max($b['durations']) : null,
                'last_at' => $b['last_at'],
                // Revenue « À vérifier » : ce qui l'a fait revenir (transferts mesurés depuis la vérification)
                'after_check' => $b['checked_at'] !== null ? ['median' => $afterMedian, 'measured' => count($after)] : null,
                'last' => $b['last'],
                'longest' => $b['longest'],
                'brand_id' => $b['brand_id'],
                // Interrupteur Transfert de la fenêtre (même PATCH que le tableau Marques) : réglage de la fiche, et s'il peut
                // passer à oui (BrandPhone::transferable, A3)
                'can_transfer' => $b['can_transfer'],
                'transferable' => $b['brand_id'] !== null && BrandPhone::transferable($b['phonenumber']),
                'checked_at' => $this->iso($b['checked_at']),
                'verified' => $verified,
            ];
        }
        usort($result, fn ($a, $b) => ($a['median'] ?? PHP_INT_MAX) <=> ($b['median'] ?? PHP_INT_MAX));

        return response()->json(['days' => $days, 'threshold' => $threshold, 'min' => $minMeasured, 'brands' => $result]);
    }

    /** Date de la base (UTC) en ISO 8601, lue par le navigateur à l'heure de Paris. */
    private function iso(?string $utc): ?string
    {
        return $utc ? \Carbon\Carbon::parse($utc, 'UTC')->toIso8601ZuluString() : null;
    }

    private function lastDigits(?string $number): string
    {
        return substr(preg_replace('/\D/', '', (string) $number), -9);
    }

    /**
     * Marque vérifiée (ou plus vérifiée) : date enregistrée sur la marque.
     */
    public function check(Request $request): JsonResponse
    {
        $validated = $request->validate(['brand_id' => 'required|integer|exists:brands,id', 'checked' => 'required|boolean']);
        DB::table('brands')->where('id', $validated['brand_id'])->update(['transfer_checked_at' => $validated['checked'] ? now() : null]);

        return response()->json(['checked_at' => $validated['checked'] ? now()->toIso8601String() : null]);
    }

    /** Durée réelle de la mise en relation, null si inconnue (pas d'enregistrement, illisible ou pas encore mesurée). */
    private function realDuration(object $r): ?int
    {
        if ($r->platform === 'selfhosted') {
            return (int) $r->duration_transfer;
        }
        if ($this->noRecord($r)) {
            return null;
        }
        $real = $r->transfer_real_duration;

        return $real === null || (int) $real === self::UNREADABLE ? null : (int) $real;
    }

    /** Transfert Voxnode sans enregistrement : adresse vide, ou fichier absent (403/404, écrit 0 par measure). */
    private function noRecord(object $r): bool
    {
        return $r->platform !== 'selfhosted' && (($r->record_transfer ?? '') === '' || ($r->transfer_real_duration !== null && (int) $r->transfer_real_duration === 0));
    }

    private function median(array $values): ?int
    {
        if (!$values) {
            return null;
        }
        sort($values);
        $n = count($values);

        return (int) round($n % 2 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2);
    }
}
