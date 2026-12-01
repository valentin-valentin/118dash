<?php

namespace App\Http\Controllers;

use App\Models\Source;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Testeurs (page Testers.vue, vue « API des sources ») : une vraie demande de numéro à l'API publique, faite par le panel
 * avec la clé de la source choisie (POST {api_url}/api/phonenumber, en-tête X-Api-Key).
 * Ce n'est pas un essai à blanc : voxnode118 renvoie le numéro en cours de la source ou en attribue un, relance son
 * routage et compte un affichage (number_displays), même pour une réponse 503 (plan.md § 1.2, réponse Q5).
 */
class ApiTesterController extends Controller
{
    /** Sources, avec leur clé : la page la masque à l'affichage et la met entière dans la commande curl (plan § 7 A1). */
    public function sources(): JsonResponse
    {
        $sources = Source::select('id', 'name', 'api_key', 'fingerprint')
            ->orderBy('name')
            ->get()
            ->map(fn ($source) => [
                'id' => $source->id,
                'label' => $source->name,
                'api_key' => $source->api_key,
                'fingerprint_required' => (bool) $source->fingerprint,
            ]);

        return response()->json($sources);
    }

    /**
     * Fait la demande pour la page et renvoie ce qui s'est vraiment passé : code, corps (JSON ou texte brut), temps de
     * réponse mesuré ici (réseau compris), URL appelée, corps envoyé, et la date d'attribution du numéro renvoyé (lue en
     * base) pour dire « attribué par cette demande » ou « déjà attribué depuis ».
     */
    public function proxy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_url' => ['required', 'string', 'max:255', 'regex:#^https?://[^\s/$.?\#].[^\s]*$#i'],
            'source_id' => 'required|exists:sources,id',
            'fingerprint' => 'nullable|string|max:255',
            'ip' => 'nullable|ip',
        ]);
        $source = Source::findOrFail($validated['source_id']);

        $body = array_filter([
            'fingerprint' => $validated['fingerprint'] ?? null,
            'ip' => $validated['ip'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
        $url = rtrim($validated['api_url'], '/').'/api/phonenumber';
        $startedAt = now();
        $start = microtime(true);
        $base = ['url' => $url, 'sent' => (object) $body, 'source_name' => $source->name, 'at' => $startedAt->toIso8601String()];

        try {
            $response = Http::withHeaders(['X-Api-Key' => $source->api_key])
                ->acceptJson()->asJson()->withoutRedirecting()->timeout(10)
                ->post($url, (object) $body);
        } catch (ConnectionException $e) {
            Log::warning('[Testeurs] API injoignable', ['url' => $url, 'source_id' => $source->id, 'error' => $e->getMessage()]);

            return response()->json($base + ['status' => 0, 'failure' => 'unreachable', 'message' => $e->getMessage(), 'duration' => $this->ms($start)]);
        } catch (\Throwable $e) {
            Log::warning('[Testeurs] demande impossible', ['url' => $url, 'source_id' => $source->id, 'error' => $e->getMessage()]);

            return response()->json($base + ['status' => 0, 'failure' => 'error', 'message' => $e->getMessage(), 'duration' => $this->ms($start)]);
        }
        $duration = $this->ms($start);
        $data = $response->json();
        $number = is_array($data) ? ($data['phonenumber'] ?? null) : null;
        $assignedAt = $number ? DB::table('phonenumbers')->where('phonenumber', $number)->whereNull('deleted_at')->value('assigned_at') : null;
        Log::info('[Testeurs] demande de numéro', ['url' => $url, 'source_id' => $source->id, 'status' => $response->status(), 'user' => auth()->user()?->email]);

        return response()->json($base + [
            'status' => $response->status(),
            'statusText' => $response->reason(),
            'data' => is_array($data) ? $data : null,
            'raw' => is_array($data) ? null : mb_substr($response->body(), 0, 20000),
            'duration' => $duration,
            // Colonne datetime sans fuseau, écrite en UTC par voxnode118
            'assigned_at' => $assignedAt ? \Carbon\Carbon::parse($assignedAt, 'UTC')->toIso8601String() : null,
        ]);
    }

    private function ms(float $start): int
    {
        return (int) round((microtime(true) - $start) * 1000);
    }
}
