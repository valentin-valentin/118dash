<?php

namespace App\Http\Middleware;

use App\Support\Agents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // Softphone : seulement l'interrupteur, les identifiants passent par /data/softphone/credentials
            'softphone' => [
                'enabled' => $request->user() !== null && config('services.softphone.enabled'),
            ],
            // Pages refaites dans le nouveau style : seules elles suivent le thème clair / sombre
            'redesigned' => config('ui.redesigned'),
            // Couleur enregistrée de chaque source, provider et company, par nom : un nom affiché comme donnée porte toujours
            // sa couleur (EntityName, PcTags), même quand la page ne reçoit que le nom
            'colors' => fn () => $request->user() === null ? null : [
                'source' => DB::table('sources')->pluck('color', 'name'),
                'provider' => DB::table('providers')->pluck('color', 'name'),
                'company' => DB::table('companies')->pluck('color', 'name'),
            ],
            // Prénom de chaque agent (identifiant voxnode => prénom) : un agent s'écrit partout « dedi031 Léontine »
            // (lib/calls.js agentFull), même quand la page ne reçoit que l'identifiant
            'agentNames' => fn () => $request->user() === null ? null : Agents::names(),
        ];
    }
}
