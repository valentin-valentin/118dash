<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Support\BrandName;
use App\Support\BrandPhone;
use App\Support\BrandTransfers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Marques : les entreprises vers lesquelles les agents transfèrent (table brands, lue par le poste des agents).
 * La vérification des numéros de transfert est sur une page à part (BrandCheckController), comme l'audit RSVA des numéros.
 */
class BrandController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Brands', ['types' => $this->types()]);
    }

    public function create(): Response
    {
        return Inertia::render('BrandSheet', $this->sheet(null));
    }

    public function store(Request $request)
    {
        $brand = Brand::create($this->validated($request));
        Log::info('[Marques] fiche créée', ['brand_id' => $brand->id, 'user' => auth()->user()?->email]);

        return redirect()->route('brands.edit', $brand)->with('brand_saved', 'created');
    }

    public function edit(Brand $brand): Response
    {
        return Inertia::render('BrandSheet', $this->sheet($brand));
    }

    public function update(Request $request, Brand $brand)
    {
        $before = $brand->only(['name', 'phonenumber', 'can_transfer']);
        $brand->update($this->validated($request, $brand));
        if ($brand->wasChanged(['name', 'phonenumber', 'can_transfer'])) {
            Log::info('[Marques] fiche modifiée', ['brand_id' => $brand->id, 'before' => $before, 'after' => $brand->only(['name', 'phonenumber', 'can_transfer']), 'user' => auth()->user()?->email]);
        }

        return redirect()->route('brands.edit', $brand)->with('brand_saved', 'updated');
    }

    /**
     * Données de la fiche (plan docs/refonte/fiche-marque/plan.md). others : les autres fiches, en bref, pour prévenir
     * « déjà le nom de X » / « déjà le numéro de X » pendant la saisie, comme la création des Marques demandées :
     * [id, nom, activée, numéro comparable, clés du nom et des autres noms].
     */
    private function sheet(?Brand $brand): array
    {
        $others = DB::table('brands')->when($brand, fn ($q) => $q->where('id', '!=', $brand->id))->orderBy('name')
            ->get(['id', 'name', 'aliases', 'enabled', 'phonenumber'])
            ->map(fn ($b) => [
                $b->id,
                (string) $b->name,
                (bool) $b->enabled,
                self::comparable($b->phonenumber),
                array_values(array_unique(array_filter(array_map([BrandName::class, 'key'], [(string) $b->name, ...BrandName::aliases($b->aliases)])))),
            ]);

        return [
            'brand' => $brand ? [...$brand->only(['id', 'name', 'aliases', 'type', 'country', 'phonenumber', 'note', 'scenario', 'image', 'icon',
                'enabled', 'can_transfer', 'can_offer_callback', 'transfer_announcement', 'never_backup']), 'updated_at' => $brand->updated_at?->toIso8601String()] : null,
            'types' => $this->types(),
            'neverBackupAvailable' => $this->hasNeverBackup(),
            'others' => $others,
            'saved' => session('brand_saved'),
            'facts' => $brand ? $this->facts($brand) : null,
        ];
    }

    /**
     * Ligne de faits sous le titre (décision 7) : transferts 30 j comme la colonne du tableau (BrandTransfers, même fenêtre
     * que la période « Dates » de la page Appels), ceux des 30 jours d'avant, le dernier, les noms ajoutés depuis les
     * demandes encore sur la fiche (mêmes que les « demande » du tableau). calls : filtres de la page Appels qui
     * retrouvent ces transferts (noms de marque des appels comptés, transférés à la marque).
     */
    private function facts(Brand $brand): array
    {
        $one = [(object) $brand->only(['id', 'name', 'phonenumber'])];
        $now = BrandTransfers::forBrands($one)[$brand->id] ?? ['n' => 0, 'last' => null, 'shared' => 1, 'names' => []];
        $prev = BrandTransfers::forBrands($one, BrandTransfers::DAYS)[$brand->id]['n'] ?? 0;
        $added = array_values(array_unique(array_intersect(BrandName::aliases($brand->aliases), $this->requestAliases($brand->id)[$brand->id] ?? [])));

        return [
            'n' => $now['n'],
            'prev' => $prev,
            'last' => $now['last'],
            'shared' => $now['shared'],
            'added' => $added,
            'calls' => $now['n'] ? http_build_query([
                'period' => 'range',
                'from' => BrandTransfers::since()->tz('Europe/Paris')->toDateString(),
                'to' => now('Europe/Paris')->toDateString(),
                'outcome' => 'to_brand',
                'brand_name' => implode(',', $now['names']),
            ]) : null,
        ];
    }

    /** Numéro comparé entre fiches : français normalisé (BrandPhone), sinon sans espaces ni séparateurs ; null si vide. */
    public static function comparable(?string $number): ?string
    {
        $raw = preg_replace('/[\s.\-()]/', '', (string) $number);

        return BrandPhone::normalize($number) ?? ($raw !== '' ? $raw : null);
    }

    /**
     * brands.never_backup (voxnode118) : la marque est toujours transférée à son propre numéro, jamais à Backup.
     * Colonne absente avant la migration de voxnode118 : ni case ni écriture ; vérifié une fois par minute.
     */
    private function hasNeverBackup(): bool
    {
        return Cache::remember('brands:has-never-backup', 60, fn () => Schema::hasColumn('brands', 'never_backup'));
    }

    /**
     * Mêmes règles que la création depuis une demande et le tableau : numéro normalisé (BrandPhone), Transfert à oui
     * seulement avec un numéro valide (BrandPhone::transferable, A3), nom avec au moins une lettre ou un chiffre.
     * Une fiche déjà « Transfert oui » sans numéro valide peut être enregistrée telle quelle (elle se corrige ici).
     */
    private function validated(Request $request, ?Brand $brand = null): array
    {
        if ($request->filled('phonenumber')) {
            $request->merge(['phonenumber' => self::comparable($request->input('phonenumber'))]);
        }
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:/\R/'],
            'type' => 'nullable|string|max:255',
            'country' => 'nullable|in:FR,BE,DE',
            // Numéro de transfert au format international : +33…, +32… ; numéros courts acceptés (+333646 : le 3646)
            'phonenumber' => ['nullable', 'string', 'regex:/^\+[1-9]\d{3,14}$/'],
            'note' => 'nullable|string',
            // Autres noms sous lesquels les agents cherchent la marque, un par ligne
            'aliases' => 'nullable|string',
            'scenario' => 'nullable|string',
            'image' => 'nullable|url|max:255',
            'icon' => 'nullable|url|max:255',
            'enabled' => 'boolean',
            'can_transfer' => 'boolean',
            'can_offer_callback' => 'boolean',
            'transfer_announcement' => 'boolean',
            ...($this->hasNeverBackup() ? ['never_backup' => 'boolean'] : []),
        ], [
            'name.required' => 'Le nom est obligatoire.',
            'name.not_regex' => 'Le nom tient sur une ligne.',
            'phonenumber.regex' => 'Numéro non reconnu : 01 23 45 67 89, +33…, +32…, +49… ou numéro court (+333646).',
            'image.url' => 'Adresse d\'image non valide (https://…).',
            'icon.url' => 'Adresse d\'icône non valide (https://…).',
        ]);
        $errors = [];
        if (BrandName::key($validated['name']) === '') {
            $errors['name'] = 'Le nom doit contenir des lettres ou des chiffres.';
        }
        $wasDead = $brand && $brand->can_transfer && !BrandPhone::transferable($brand->phonenumber) && $brand->phonenumber === ($validated['phonenumber'] ?? null);
        if (($validated['can_transfer'] ?? false) && !BrandPhone::transferable($validated['phonenumber'] ?? null) && !$wasDead) {
            $errors['can_transfer'] = 'Transfert impossible sans numéro de transfert valide.';
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
        $validated['name'] = trim($validated['name']);
        if (isset($validated['aliases'])) {
            $validated['aliases'] = implode("\n", BrandName::aliases($validated['aliases'])) ?: null;
        }

        return $validated;
    }

    private function types(): array
    {
        return Brand::query()->whereNotNull('type')->where('type', '!=', '')->distinct()->orderBy('type')->pluck('type')->all();
    }

    public function data(Request $request): JsonResponse
    {
        $query = Brand::query();

        if ($request->filled('search')) {
            $search = trim($request->search);
            $digits = preg_replace('/\D/', '', $search);
            // Même règle que le softphone : clé du nom (accents, casse, espaces, ponctuation ignorés) sur le nom et les alias
            $key = BrandName::key($search);
            $ids = $key === '' ? [] : Brand::query()->get(['id', 'name', 'aliases'])
                ->filter(fn ($b) => collect([$b->name, ...BrandName::aliases($b->aliases)])->contains(fn ($n) => str_contains(BrandName::key($n), $key)))
                ->pluck('id')->all();
            $query->where(function ($q) use ($search, $digits, $ids) {
                $q->where('name', 'like', "%{$search}%")->orWhereIn('id', $ids);
                // « 01 23 45 », « 0123… » ou « +33123… » : on compare les chiffres sans le 0 initial
                if (strlen($digits) >= 4) {
                    $q->orWhere('phonenumber', 'like', '%' . ltrim(preg_replace('/^(33|32|49)/', '', $digits), '0') . '%');
                }
            });
        }
        foreach (['enabled', 'can_transfer', 'transfer_announcement'] as $flag) {
            if ($request->filled($flag)) {
                $query->where($flag, $request->input($flag) === 'yes');
            }
        }
        if ($request->filled('type')) {
            $query->whereIn('type', explode(',', $request->type));
        }
        if ($request->filled('country')) {
            $query->whereIn('country', explode(',', $request->country));
        }
        match ($request->input('phonenumber')) {
            'yes' => $query->whereNotNull('phonenumber')->where('phonenumber', '!=', ''),
            'no' => $query->where(fn ($q) => $q->whereNull('phonenumber')->orWhere('phonenumber', '')),
            default => null,
        };

        // Vérifications (plan Marques § 10) : listes calculées sur toutes les fiches, triées par la valeur en double
        $order = null;
        $fromRequests = $this->requestAliases();
        switch ($request->input('check')) {
            case 'no_number_transfer':
                // Même règle que l'interrupteur (BrandPhone::transferable) : sans numéro, ou numéro qui ne peut pas recevoir de transfert (A10)
                $query->whereIn('id', DB::table('brands')->where('can_transfer', true)->get(['id', 'phonenumber'])
                    ->reject(fn ($b) => BrandPhone::transferable($b->phonenumber))->pluck('id')->all() ?: [0]);
                break;
            case 'bad_number':
                $query->whereIn('id', DB::table('brands')->whereNotNull('phonenumber')->where('phonenumber', '!=', '')->get(['id', 'phonenumber'])
                    ->filter(fn ($b) => self::uncomparable($b->phonenumber))->pluck('id')->all());
                break;
            case 'same_name':
            case 'same_number':
                $byName = $request->input('check') === 'same_name';
                $groups = DB::table('brands')->get(['id', 'name', 'phonenumber'])
                    ->map(fn ($b) => ['id' => $b->id, 'v' => $byName ? BrandName::key($b->name) : BrandPhone::normalize($b->phonenumber)])
                    ->filter(fn ($b) => $b['v'])->groupBy('v')->filter(fn ($g) => $g->count() > 1)->sortKeys();
                $order = $groups->flatten(1)->pluck('id')->all();
                $query->whereIn('id', $order ?: [0]);
                break;
            case 'from_request':
                $query->whereIn('id', array_keys($fromRequests) ?: [0]);
                break;
        }

        // Transferts des 30 derniers jours et leur durée, pour toutes les fiches (gardés 5 min) : même règle que la palette et les
        // candidates des Marques demandées (BrandTransfers : fiches au même nom comptées par numéro, transferts communs
        // signalés, A6) ; calculés pour toute la liste, ils se trient comme les autres colonnes
        $transfers = BrandTransfers::all();
        $durations = BrandTransfers::allDurations();

        $sortable = ['id', 'name', 'type', 'country', 'enabled', 'can_transfer', 'transfer_announcement', 'updated_at', 'transfers_30d', 'duration'];
        $sort = in_array($request->sort, $sortable) ? $request->sort : 'name';
        $dir = $request->dir === 'desc' ? 'desc' : 'asc';
        $perPage = min((int) $request->input('per_page', 50), 500);
        if ($order && !$request->filled('sort')) {
            $query->orderByRaw('FIELD(id, ' . implode(',', array_map('intval', $order)) . ')');
        } elseif (in_array($sort, ['transfers_30d', 'duration'], true)) {
            // Tri sur une valeur calculée : ordre des fiches filtrées établi ici, puis la page lue dans cet ordre. Durée : la
            // moyenne ; fiches sans transfert toujours en dernier ; à égalité, le nom
            $value = fn ($id) => $sort === 'transfers_30d' ? ($transfers[$id]['n'] ?? 0) : ($durations[$id]['avg'] ?? null);
            $ids = (clone $query)->orderBy('name')->orderBy('id')->pluck('id')->all();
            $rank = array_flip($ids);
            usort($ids, function ($a, $b) use ($value, $dir, $rank) {
                [$va, $vb] = [$value($a), $value($b)];
                if ($va === null || $vb === null) {
                    return ($va === null) <=> ($vb === null) ?: $rank[$a] <=> $rank[$b];
                }

                return ($dir === 'desc' ? $vb <=> $va : $va <=> $vb) ?: $rank[$a] <=> $rank[$b];
            });
            $query->orderByRaw($ids ? 'FIELD(id, ' . implode(',', array_map('intval', $ids)) . ')' : 'id');
        } else {
            $query->orderBy($sort, $dir)->orderBy('id');
        }
        $paginator = $query->paginate($perPage);

        return response()->json([
            'items' => collect($paginator->items())->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'aliases' => BrandName::aliases($b->aliases),
                // Autres noms ajoutés depuis une demande (brand_requests.added_aliases) : marqués « demande »
                'from_request' => array_values(array_intersect(BrandName::aliases($b->aliases), $fromRequests[$b->id] ?? [])),
                'type' => $b->type,
                'country' => $b->country,
                'phonenumber' => $b->phonenumber,
                'norm' => BrandPhone::normalize($b->phonenumber),
                'enabled' => (bool) $b->enabled,
                'can_transfer' => (bool) $b->can_transfer,
                'transfer_announcement' => (bool) $b->transfer_announcement,
                'updated_at' => $b->updated_at?->toDateTimeString(),
                'transfers_30d' => $transfers[$b->id]['n'] ?? 0,
                'transfers_shared' => $transfers[$b->id]['shared'] ?? 1,
                // Transfert peut passer à oui (BrandPhone::transferable : même règle qu'à l'association et à la création, A3)
                'transferable' => BrandPhone::transferable($b->phonenumber),
                'transfer_avg_30d' => $durations[$b->id]['avg'] ?? null,
                'transfer_median_30d' => $durations[$b->id]['median'] ?? null,
            ]),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
        ]);
    }

    /** Numéro non comparable : renseigné mais ni +33 à 9 chiffres, ni +32, ni numéro court (+33 suivi de 4 à 6 chiffres). */
    public static function uncomparable(?string $number): bool
    {
        $n = preg_replace('/\s+/', '', (string) $number);

        return $n !== '' && !BrandPhone::normalize($n) && !preg_match('/^\+32\d{8,9}$/', $n) && !preg_match('/^\+33\d{4,6}$/', $n);
    }

    /** Autres noms ajoutés depuis une demande, par fiche : [brand_id => [noms]] (demandes associées ou créées ; une fiche seule avec $brandId). */
    private function requestAliases(?int $brandId = null): array
    {
        $out = [];
        foreach (DB::table('brand_requests')->whereIn('status', ['linked', 'created'])->when($brandId, fn ($q) => $q->where('brand_id', $brandId))->whereNotNull('brand_id')->whereNotNull('added_aliases')->get(['brand_id', 'added_aliases']) as $r) {
            $out[$r->brand_id] = [...($out[$r->brand_id] ?? []), ...BrandName::aliases($r->added_aliases)];
        }

        return $out;
    }

    /**
     * Interrupteurs du tableau : Transfert et Message avant transfert, appliqués tout de suite (sans confirmation).
     * Transfert à oui seulement avec un numéro de transfert. Renvoie la marque à jour et l'état d'avant (pour Annuler).
     */
    public function flags(Request $request, Brand $brand): JsonResponse
    {
        $d = $request->validate(['can_transfer' => 'nullable|boolean', 'transfer_announcement' => 'nullable|boolean']);

        return DB::transaction(function () use ($d, $brand) {
            $b = Brand::whereKey($brand->id)->lockForUpdate()->firstOrFail();
            if (($d['can_transfer'] ?? false) && !BrandPhone::transferable($b->phonenumber)) {
                return response()->json(['message' => 'Sans numéro de transfert.'], 422);
            }
            $before = ['can_transfer' => (bool) $b->can_transfer, 'transfer_announcement' => (bool) $b->transfer_announcement];
            $b->fill(array_filter($d, fn ($v) => $v !== null));
            if ($b->isDirty()) {
                $b->save();
                Log::info('[Marques] réglage', ['brand_id' => $b->id, 'before' => $before, 'after' => $b->only(['can_transfer', 'transfer_announcement']), 'user' => auth()->user()?->email]);
            }

            return response()->json([
                'brand' => ['id' => $b->id, 'name' => $b->name, 'can_transfer' => (bool) $b->can_transfer, 'transfer_announcement' => (bool) $b->transfer_announcement, 'updated_at' => $b->updated_at?->toDateTimeString()],
                'before' => $before,
            ]);
        });
    }

    public function stats(): JsonResponse
    {
        $row = DB::table('brands')->selectRaw("
            COUNT(*) AS total,
            SUM(enabled = 1) AS active,
            SUM(enabled = 0) AS inactive,
            SUM(phonenumber IS NULL OR phonenumber = '') AS without_number
        ")->first();

        return response()->json(array_map('intval', (array) $row));
    }
}
