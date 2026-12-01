<?php

namespace App\Http\Controllers;

use App\Models\Phonenumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Audit RSVA : vérifie auprès de l'API interne Numero08 que nos numéros
 * sont toujours officiellement en service. La page Numéros (vue Audit RSVA) appelle
 * check() pour chaque numéro, quatre à la fois.
 */
class RsvaAuditController extends Controller
{
    private const API_URL = 'https://numero08.com/internal/number-status';

    private const API_TOKEN = '84571f727c1a5d0d1dfeac41b094b81e0b390086d264bd9f';

    // Tous nos numéros doivent être à 0,80 € / min (code tarif RSVA)
    private const EXPECTED_TARIFF = 'D080';

    /**
     * Liste des numéros à vérifier : les filtres de la vue Parc (Phonenumber::scopeFilter), ou une sélection (ids).
     */
    public function numbers(Request $request): JsonResponse
    {
        $numbers = Phonenumber::with(['company:id,name', 'provider:id,name', 'source:id,name'])
            ->filter($request->all())
            ->get()
            // Vérifiés et affichés dans cet ordre : provider, puis company, puis numéro
            ->sortBy([
                fn ($a, $b) => strcasecmp($a->provider->name ?? "\u{10FFFF}", $b->provider->name ?? "\u{10FFFF}"),
                fn ($a, $b) => strcasecmp($a->company->name ?? "\u{10FFFF}", $b->company->name ?? "\u{10FFFF}"),
                fn ($a, $b) => strcmp($a->phonenumber, $b->phonenumber),
            ])
            ->values()
            ->map(fn (Phonenumber $p) => [
                'id' => $p->id,
                'phonenumber' => $p->phonenumber,
                'source' => $p->assigned_at && (! $p->real_expires_at || $p->real_expires_at->isFuture()) ? $p->source?->name : null,
                'display_end' => $p->display_expires_at?->toIso8601String(),
                'will_be_deleted' => (bool) $p->will_be_deleted && ! $p->trashed(),
                'deleted' => $p->trashed(),
                'company' => $p->company?->name,
                'provider' => $p->provider?->name,
            ]);

        return response()->json($numbers);
    }

    /**
     * Statut officiel d'un numéro.
     */
    public function check(Phonenumber $phonenumber): JsonResponse
    {
        try {
            $response = Http::timeout(15)->acceptJson()->get(self::API_URL, [
                'token' => self::API_TOKEN,
                'number' => $phonenumber->phonenumber,
            ]);
        } catch (ConnectionException $e) {
            // Phrase sans jargon dans la page ; le détail technique en infobulle (revue O8, finition 3)
            return response()->json(['group' => 'error', 'error' => 'Numero08 injoignable', 'detail' => $e->getMessage()]);
        }

        // Limite de 120 appels / minute atteinte : la page attend puis réessaie
        if ($response->status() === 429) {
            return response()->json(['message' => 'Limite de débit atteinte'], 429);
        }

        if (!$response->successful()) {
            return response()->json([
                'group' => 'error',
                'error' => match ($response->status()) {
                    404 => 'Accès à Numero08 refusé',
                    422 => 'Numéro refusé par Numero08',
                    default => 'Numero08 n\'a pas répondu',
                },
                'detail' => match ($response->status()) {
                    404 => 'Jeton d\'accès invalide (HTTP 404)',
                    422 => (string) ($response->json('error') ?? $response->body()),
                    default => "HTTP {$response->status()}",
                },
            ]);
        }

        $data = $response->json();

        if (empty($data['known']) || empty($data['found'])) {
            return response()->json([
                'group' => 'unknown',
                'status_label' => ($data['reason'] ?? null) === 'not_in_registry'
                    ? 'Inconnu'
                    : 'Aucun état en vigueur',
                'public_url' => $data['public_url'] ?? null,
            ]);
        }

        $tariff = $data['tariff']['code'] ?? null;

        return response()->json([
            // Retiré, fermé ou sans service déclaré : même chose pour nous.
            // En service mais pas au bon tarif : groupe à part.
            'group' => match ($data['status'] ?? null) {
                'active' => $tariff === self::EXPECTED_TARIFF ? 'active' : 'bad_tariff',
                'withdrawn', 'closed', 'undeclared' => 'inactive',
                default => 'unknown',
            },
            'status_label' => ($data['status'] ?? null) === 'active' ? 'En service' : ($data['status_label'] ?? null),
            'tariff_code' => $tariff,
            'tariff_label' => $data['tariff']['label'] ?? null,
            'tariff_ok' => $tariff === self::EXPECTED_TARIFF,
            'operator' => $data['operator']['name'] ?? null,
            'holder' => $data['holder']['name'] ?? null,
            'service' => $data['service']['name'] ?? null,
            'since' => $data['period']['from'] ?? null,
            'public_url' => $data['public_url'] ?? null,
        ]);
    }
}
