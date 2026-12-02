<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Service (GET /pilotage de voxnode118) : le service rendu par plateforme, demi-heure par demi-heure, jour par jour,
 * semaine par semaine, semaine type, les appels mis en file par cause et les équipes. Tous les chiffres viennent de l'API ;
 * la page ne fait que les sommes et les écarts. Exemples d'appels non distribués chez Voxnode : GET /voxnode-queue-examples.
 */
class PilotageController extends Controller
{
    public function index(): Response
    {
        // Le jour du serveur (Paris), pas celui du navigateur. hours : le réglage settings.opening_hours, le même que Live
        // (« 07:59 – 20:00 ») ; la grille de Service reste en demi-heures, l'heure d'ouverture dite est celle du réglage
        $hours = json_decode((string) DB::table('settings')->where('key', 'opening_hours')->value('value'), true);

        return Inertia::render('Service', ['today' => Carbon::now('Europe/Paris')->format('Y-m-d'), 'hours' => is_array($hours) ? $hours : null]);
    }

    public function data(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => 'nullable|in:today,day,week,weeks',
            'date' => 'nullable|required_if:period,day|date_format:Y-m-d',
            'until' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'week' => ['nullable', 'regex:/^\d{4}-W\d{2}$/'],
            'weeks' => 'nullable|integer|between:1,26',
            'end' => ['nullable', 'regex:/^\d{4}-W\d{2}$/'],
            'team' => ['nullable', 'string', 'regex:/^[a-z0-9_-]{1,40}$/'],
        ]);
        abort_unless(config('services.telephony_api.url') && config('services.telephony_api.token'), 404);

        $period = $validated['period'] ?? 'today';
        $params = ['period' => $period, 'team' => $validated['team'] ?? 'all'];
        if ($period === 'day') {
            $params['date'] = $validated['date'];
        }
        // Coupure à une heure (un jour seulement) : J-7 sur les mêmes demi-heures qu'aujourd'hui
        if ($period === 'day' && isset($validated['until'])) {
            $params['until'] = $validated['until'];
        }
        if ($period === 'week' && isset($validated['week'])) {
            $params['week'] = $validated['week'];
        }
        if ($period === 'weeks') {
            $params['weeks'] = (int) ($validated['weeks'] ?? 4);
            if (isset($validated['end'])) {
                $params['end'] = $validated['end'];
            }
        }

        if ($period === 'today') {
            return response()->json($this->cut($params));
        }
        // Semaine en cours : aujourd'hui coupé à la même heure, et la semaine d'avant sur les mêmes jours (API)
        if ($period === 'week' && ($params['week'] ?? null) === Carbon::now('Europe/Paris')->format('o-\\WW')) {
            return response()->json($this->cut($params));
        }

        return response()->json($this->fetch('/pilotage', $params));
    }

    /**
     * Aujourd'hui (ou la semaine en cours), calculé ici en heure de Paris : coupé à la dernière demi-heure dont tous les
     * appels sont terminés (plancher à la demi-heure de maintenant − 30 min), sans coupure une fois le service fermé.
     * meta donne le jour, la coupure et la date de J-7, que la page demande avec la même coupure.
     */
    private function cut(array $params): array
    {
        $now = Carbon::now('Europe/Paris');
        $cut = $now->copy()->subMinutes(30);
        $until = $cut->format('H').':'.($cut->minute < 30 ? '00' : '30');
        $result = $this->fetch('/pilotage', $params + ['until' => $until]);
        if ($result['ok'] ?? false) {
            // Fermeture du jour : fin de la dernière demi-heure ouverte de la ligne d'aujourd'hui
            $rows = $result['data']['rows'] ?? [];
            $row = collect($rows)->firstWhere('key', $now->format('Y-m-d')) ?? ($params['period'] === 'today' ? ($rows[0] ?? null) : null);
            $open = array_values(array_filter($row['cells'] ?? [], fn ($c) => ($c['state'] ?? '') !== 'closed'));
            $last = $open ? $open[count($open) - 1]['slot'] : null;
            $closes = $last ? Carbon::parse($now->format('Y-m-d').' '.$last, 'Europe/Paris')->addMinutes(30)->format('H:i') : null;
            $started = collect($row['cells'] ?? [])->contains(fn ($c) => ($c['state'] ?? '') === 'open');
            if ($params['period'] === 'week' && $row && $open && !$started && count($result['data']['days'] ?? []) > 1) {
                // Semaine en cours avant l'ouverture du jour : ni aujourd'hui ni le même jour de la semaine d'avant (coupé à
                // l'ouverture) ne comptent ; la semaine s'arrête à hier, des deux côtés (O1)
                $until = null;
                $result = $this->fetch('/pilotage', $params + ['until' => $open[0]['slot']]);
                if ($result['ok'] ?? false) {
                    $result['data'] = $this->withoutLastDay($result['data']);
                    if (is_array($result['data']['previous'] ?? null)) {
                        $result['data']['previous'] = $this->withoutLastDay($result['data']['previous']);
                    }
                }
            } elseif ($closes && $until >= $closes) {
                $until = null;
                $result = $this->fetch('/pilotage', $params);
            }
        }
        $result['meta'] = ['today' => $now->format('Y-m-d'), 'until' => $until, 'prevDate' => $now->copy()->subDays(7)->format('Y-m-d')];

        return $result;
    }

    /** Une période sans son dernier jour (jours, lignes de la grille, nombre de jours couverts, fin). */
    private function withoutLastDay(array $d): array
    {
        $last = $d['to'] ?? null;
        if (!$last) {
            return $d;
        }
        $d['days'] = array_values(array_filter($d['days'] ?? [], fn ($x) => ($x['date'] ?? null) !== $last));
        $d['rows'] = array_values(array_filter($d['rows'] ?? [], fn ($x) => ($x['key'] ?? null) !== $last));
        if (isset($d['coverage']['days'])) {
            $d['coverage']['days']--;
        }
        $d['to'] = Carbon::parse($last)->subDay()->format('Y-m-d');

        return $d;
    }

    /** Appels laissés en file chez Voxnode alors que des agents étaient libres (un jour). */
    public function voxnodeExamples(Request $request): JsonResponse
    {
        $validated = $request->validate(['date' => 'required|date_format:Y-m-d']);
        abort_unless(config('services.telephony_api.url') && config('services.telephony_api.token'), 404);

        return response()->json($this->fetch('/voxnode-queue-examples', ['date' => $validated['date']]));
    }

    /** Réponse de l'API (60 s en cache) ; une erreur n'est jamais mise en cache. */
    private function fetch(string $path, array $params): array
    {
        $key = 'telephony-api:'.md5(config('services.telephony_api.url')).':'.trim($path, '/').':'.http_build_query($params);
        if (is_array($hit = Cache::get($key))) {
            return $hit;
        }
        try {
            $response = Http::withToken(config('services.telephony_api.token'))
                ->acceptJson()
                ->timeout(30)
                ->get(rtrim(config('services.telephony_api.url'), '/').$path, $params);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'unreachable'];
        }
        $data = $response->successful() ? $response->json() : null;
        if (!is_array($data)) {
            return ['ok' => false, 'error' => "HTTP {$response->status()}"];
        }
        $result = ['ok' => true, 'data' => $data];
        Cache::put($key, $result, 60);

        return $result;
    }
}
