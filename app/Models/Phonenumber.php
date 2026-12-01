<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Phonenumber extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'provider_id',
        'only_source_id',
        'source_id',
        'phonenumber',
        'custom_routing_data',
        'telon_routing_id',
        'assigned_at',
        'display_expires_at',
        'real_expires_at',
        'last_assigned_at',
        'total_assignments',
        'total_calls',
        'total_duration',
        'current_endpoint',
        'last_routed_at',
        'routing_error',
        'routing_error_at',
        'will_be_deleted',
        'sip_registered',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'display_expires_at' => 'datetime',
        'real_expires_at' => 'datetime',
        'last_assigned_at' => 'datetime',
        'last_routed_at' => 'datetime',
        'routing_error_at' => 'datetime',
        'total_assignments' => 'integer',
        'total_calls' => 'integer',
        'total_duration' => 'integer',
        'will_be_deleted' => 'boolean',
        'sip_registered' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function onlySource(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'only_source_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssignmentHistory::class);
    }

    /**
     * Filtres de la page Numéros (vue Parc et Audit RSVA). Valeurs en listes séparées par des virgules (adresse de la page) :
     *   q : numéro, en partie, sous toute forme (« 0891 24 », « +33 8 91 ») ;
     *   company_id, provider_id ; only_source_id, source_id (« none » = aucune) ;
     *   platform : selfhosted, voxnode, free, switching, unknown ;
     *   routing : issue | ok (règle unique, issueConstraint) ; activity : idle30 (aucune assignation en 30 jours) ;
     *   assigned : yes (assigned_at rempli) | no (vide) ;
     *   state : active (par défaut) | deleted | all ; ids : identifiants précis.
     */
    public function scopeFilter($query, array $f)
    {
        $list = fn ($k) => array_values(array_filter(explode(',', (string) ($f[$k] ?? '')), fn ($v) => $v !== ''));

        match ($f['state'] ?? 'active') {
            'deleted' => $query->onlyTrashed(),
            'all' => $query->withTrashed(),
            default => null,
        };

        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $query->where('phonenumber', 'like', '%'.self::searchFragment($q).'%');
        }
        if ($ids = $list('ids')) {
            $query->whereIn('id', array_map('intval', $ids));
        }
        foreach (['company_id', 'provider_id'] as $k) {
            if ($v = $list($k)) {
                $query->whereIn($k, array_map('intval', $v));
            }
        }
        foreach (['only_source_id', 'source_id'] as $k) {
            if ($v = $list($k)) {
                $none = in_array('none', $v, true);
                $ids = array_map('intval', array_diff($v, ['none']));
                $query->where(fn ($q) => $q
                    ->when($ids, fn ($q) => $q->orWhereIn($k, $ids))
                    ->when($none, fn ($q) => $q->orWhereNull($k)));
            }
        }
        if ($v = $list('platform')) {
            $endpoints = config('services.sip_endpoints');
            $query->where(function ($q) use ($v, $endpoints) {
                foreach ($v as $p) {
                    match ($p) {
                        'selfhosted', 'voxnode' => $q->orWhere(fn ($q) => $q->where('current_endpoint', $endpoints[$p])
                            ->whereNot(fn ($q) => self::switchingConstraint($q))),
                        'free' => $q->orWhere('current_endpoint', $endpoints['free']),
                        'unknown' => $q->orWhereNull('current_endpoint'),
                        'switching' => $q->orWhere(fn ($q) => self::switchingConstraint($q)),
                        default => null,
                    };
                }
            });
        }
        match ($f['routing'] ?? null) {
            'issue' => $query->where(fn ($q) => self::issueConstraint($q)),
            'ok' => $query->whereNot(fn ($q) => self::issueConstraint($q)),
            default => null,
        };
        match ($f['assigned'] ?? null) {
            'yes' => $query->whereNotNull('assigned_at'),
            'no' => $query->whereNull('assigned_at'),
            default => null,
        };
        if (($f['activity'] ?? null) === 'idle30') {
            $query->whereNotExists(fn ($q) => $q->from('assignment_history')->whereColumn('assignment_history.phonenumber_id', 'phonenumbers.id')
                ->where('start_at', '>=', now()->subDays(30)));
        }

        return $query;
    }

    /** Morceau de numéro cherché, ramené à la forme stockée (+33…) : « 08 91 24 » → « +33891 24 » sans espaces. */
    public static function searchFragment(string $q): string
    {
        $s = preg_replace('/[\s.\-()]/', '', $q);

        return preg_replace('/^(\+33|0033|0)/', '+33', $s);
    }

    /**
     * Routage à corriger : règle unique (bloc « À corriger », filtre, colonne, pastille du menu), donnée par voxnode118
     * (plan.md, réponse N7 ; c'est celle de son contrôle ReconcilePhoneRouting). Numéros non supprimés seulement. Deux cas :
     *   error : le provider a renvoyé une erreur (routing_error) ;
     *   wrong : attribué (assigned_at), fin réelle à venir, et routé ailleurs que sur la plateforme attendue
     *           (notre serveur si target = selfhosted ou si le provider est TelOn, sinon Voxnode), le dernier routage
     *           datant de plus de 10 min (un cycle de nouveaux essais dure 4 à 5 min : décision du coordinateur).
     * Un numéro libre (assigned_at nul) n'est jamais à corriger.
     */
    public const ISSUE_MARGIN_MINUTES = 10;

    /** Driver du provider dont les numéros passent par notre serveur (N7). */
    public const SELFHOSTED_DRIVER = 'tel_on';

    public static function issueConstraint($q)
    {
        $e = config('services.sip_endpoints');
        $limit = now()->subMinutes(self::ISSUE_MARGIN_MINUTES);
        $telon = Provider::where('driver', self::SELFHOSTED_DRIVER)->pluck('id')->all() ?: [0];

        return $q->whereNull('phonenumbers.deleted_at')->where(fn ($q) => $q
            ->whereNotNull('routing_error')
            ->orWhere(fn ($q) => $q->whereNotNull('assigned_at')
                ->where('real_expires_at', '>', now())
                ->where(fn ($q) => $q->whereNull('last_routed_at')->orWhere('last_routed_at', '<', $limit))
                ->where(fn ($q) => $q
                    // Attendu : notre serveur
                    ->where(fn ($q) => $q->where(fn ($q) => $q->where('target', 'selfhosted')->orWhereIn('provider_id', $telon))
                        ->where(fn ($q) => $q->whereNull('current_endpoint')->orWhere('current_endpoint', '!=', $e['selfhosted'])))
                    // Attendu : Voxnode
                    ->orWhere(fn ($q) => $q->where(fn ($q) => $q->whereNull('target')->orWhere('target', '!=', 'selfhosted'))
                        ->whereNotIn('provider_id', $telon)
                        ->where(fn ($q) => $q->whereNull('current_endpoint')->orWhere('current_endpoint', '!=', $e['voxnode']))))));
    }

    /** Plateforme attendue pour ce numéro quand il est attribué : selfhosted (target ou TelOn) ou voxnode. */
    public function expectedPlatform(): string
    {
        $telon = $this->relationLoaded('provider') ? $this->provider?->driver === self::SELFHOSTED_DRIVER
            : Provider::where('id', $this->provider_id)->where('driver', self::SELFHOSTED_DRIVER)->exists();

        return $this->target === 'selfhosted' || $telon ? 'selfhosted' : 'voxnode';
    }

    /**
     * Le cas de routage à corriger de ce numéro (même règle que issueConstraint), ou null :
     *   ['case' => 'error', 'since', 'message'] ou ['case' => 'wrong', 'since', 'current', 'expected'].
     */
    public function issue(): ?array
    {
        if ($this->trashed()) {
            return null;
        }
        if ($this->routing_error !== null) {
            return ['case' => 'error', 'since' => $this->routing_error_at ?? $this->last_routed_at, 'message' => $this->routing_error];
        }
        $now = now();
        $assigned = $this->assigned_at !== null && $this->real_expires_at !== null && $this->real_expires_at->gt($now);
        $settled = $this->last_routed_at === null || $this->last_routed_at->lt($now->copy()->subMinutes(self::ISSUE_MARGIN_MINUTES));
        if (! $assigned || ! $settled) {
            return null;
        }
        $expected = $this->expectedPlatform();
        $current = $this->platformState()['current'];
        if ($current === $expected) {
            return null;
        }

        // Mal routé depuis le dernier routage (celui qui l'a laissé ailleurs), ou depuis l'attribution
        return ['case' => 'wrong', 'since' => $this->last_routed_at ?? $this->assigned_at, 'current' => $current, 'expected' => $expected];
    }

    /**
     * Numéro attribué (source et expiration réelle à venir) dont la plateforme attendue (target ou TelOn : notre serveur ;
     * sinon Voxnode) n'est pas celle où il est routé : le job de routage le bascule, quelques secondes en principe.
     */
    private static function switchingConstraint($query)
    {
        $endpoints = config('services.sip_endpoints');
        $telon = Provider::where('driver', self::SELFHOSTED_DRIVER)->pluck('id')->all() ?: [0];

        return $query->whereNotNull('source_id')
            ->where('real_expires_at', '>', now())
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('target', 'selfhosted')->orWhereIn('provider_id', $telon))
                    ->where('current_endpoint', $endpoints['voxnode']))
                ->orWhere(fn ($q) => $q->where(fn ($q) => $q->whereNull('target')->orWhere('target', '!=', 'selfhosted'))
                    ->whereNotIn('provider_id', $telon)
                    ->where('current_endpoint', $endpoints['selfhosted'])));
    }

    /**
     * Plateforme du numéro pour l'affichage : où il est routé, et vers où il bascule le cas échéant.
     *
     * @return array{current: string, switching_to: ?string}
     */
    public function platformState(): array
    {
        $endpoints = config('services.sip_endpoints');
        $current = match ($this->current_endpoint) {
            null => 'unknown',
            $endpoints['selfhosted'] => 'selfhosted',
            $endpoints['voxnode'] => 'voxnode',
            $endpoints['free'] => 'free',
            default => 'other',
        };
        $assigned = $this->source_id !== null && $this->real_expires_at && $this->real_expires_at->isFuture();
        $wanted = $this->expectedPlatform();
        $switching = $assigned && in_array($current, ['selfhosted', 'voxnode'], true) && $current !== $wanted;

        return ['current' => $current, 'switching_to' => $switching ? $wanted : null];
    }

    // Scope pour les numéros actifs (non supprimés)
    public function scopeActive($query)
    {
        return $query->whereNull('deleted_at');
    }

    // Scope pour les numéros supprimés uniquement
    public function scopeOnlyTrashed($query)
    {
        return $query->whereNotNull('deleted_at');
    }

    // Scope pour les numéros assignés
    public function scopeAssigned($query)
    {
        return $query->whereNotNull('assigned_at');
    }

    // Scope pour les numéros non assignés
    public function scopeUnassigned($query)
    {
        return $query->whereNull('assigned_at');
    }

    // Scope pour les numéros avec erreur de routing
    public function scopeWithRoutingError($query)
    {
        return $query->whereNotNull('routing_error');
    }
}
