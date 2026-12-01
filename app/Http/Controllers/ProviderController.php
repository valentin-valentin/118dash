<?php

namespace App\Http\Controllers;

use App\Models\Provider;
use Illuminate\Http\JsonResponse;

/**
 * Lecture gardée pour Live (« Fournisseurs chez nous »). La page des fournisseurs est SupplierController.
 */
class ProviderController extends Controller
{
    /**
     * Fournisseurs routables sur notre serveur SIP (config.selfhosted), pour la page Live.
     */
    public function selfhostedList(): JsonResponse
    {
        return response()->json(
            Provider::orderBy('name')->get(['id', 'name', 'enabled', 'color', 'config'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'enabled' => (bool) $p->enabled, 'color' => $p->color, 'selfhosted' => (bool) ($p->config['selfhosted'] ?? false)])
                ->values(),
        );
    }
}
