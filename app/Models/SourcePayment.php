<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mouvement du solde d'une source : credit (ajout au solde) ou debit (paiement versé).
 * Transfert entre deux sources = un debit et un credit de même seconde, même montant, sources différentes (une seule règle
 * pour tout le panel, sans lire le texte du motif ; glossaire « Soldes des sources »).
 * Auteur (user_id) : la colonne est demandée à voxnode118 (plan Sources, Q13) ; lue et écrite seulement si elle existe.
 */
class SourcePayment extends Model
{
    use HasFactory;

    const TYPE_CREDIT = 'credit';
    const TYPE_DEBIT = 'debit';

    /** Interne : exclue du calcul du reverse par voxnode118 (app:compute-source-payouts), son solde ne bouge jamais (réponse S2) */
    const INTERNAL_SOURCE_ID = 1;

    protected $fillable = [
        'source_id',
        'amount',
        'type',
        'description',
        'user_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public static function hasUser(): bool
    {
        static $has = null;

        return $has ??= Cache::remember('source_payments:has-user-id', 3600, fn () => Schema::hasColumn('source_payments', 'user_id'));
    }

    /** Sous-requête : id de l'autre moitié du transfert de la ligne « p », ou NULL */
    public static function pairSub(string $alias = 'p'): Builder
    {
        return DB::table('source_payments as q')->select('q.id')
            ->whereColumn('q.created_at', "{$alias}.created_at")->whereColumn('q.amount', "{$alias}.amount")
            ->whereColumn('q.type', '<>', "{$alias}.type")->whereColumn('q.source_id', '<>', "{$alias}.source_id")
            ->orderBy('q.id')->limit(1);
    }

    /**
     * Dernier paiement versé (debit hors transfert) par source : ['at' => ISO UTC, 'amount' => float, 'by' => nom ou null].
     */
    public static function lastPayments(?array $sourceIds = null): array
    {
        $q = DB::table('source_payments as p')->where('p.type', self::TYPE_DEBIT)
            ->whereNotExists(fn ($w) => $w->from('source_payments as q')->whereColumn('q.created_at', 'p.created_at')->whereColumn('q.amount', 'p.amount')
                ->where('q.type', self::TYPE_CREDIT)->whereColumn('q.source_id', '<>', 'p.source_id'))
            ->when($sourceIds, fn ($q) => $q->whereIn('p.source_id', $sourceIds))
            ->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->select('p.source_id', 'p.amount', 'p.created_at');
        if (self::hasUser()) {
            $q->leftJoin('users as u', 'u.id', '=', 'p.user_id')->addSelect('u.name as by');
        }
        $out = [];
        foreach ($q->get() as $r) {
            $out[$r->source_id] ??= [
                'at' => \Carbon\CarbonImmutable::parse($r->created_at, 'UTC')->toIso8601ZuluString(),
                'amount' => (float) $r->amount,
                'by' => $r->by ?? null,
            ];
        }

        return $out;
    }

    /** Destination du dernier transfert parti de chaque source : [source_id => source_id] */
    public static function lastTransferDestinations(): array
    {
        $rows = DB::table('source_payments as p')->where('p.type', self::TYPE_DEBIT)
            ->join('source_payments as q', fn ($j) => $j->on('q.created_at', '=', 'p.created_at')->on('q.amount', '=', 'p.amount')
                ->where('q.type', self::TYPE_CREDIT)->on('q.source_id', '<>', 'p.source_id'))
            ->orderByDesc('p.created_at')->orderByDesc('p.id')->get(['p.source_id as from', 'q.source_id as to']);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->from] ??= (int) $r->to;
        }

        return $out;
    }

    /** Origine du dernier transfert reçu par chaque source : [source_id => source_id] */
    public static function lastTransferOrigins(): array
    {
        $rows = DB::table('source_payments as p')->where('p.type', self::TYPE_CREDIT)
            ->join('source_payments as q', fn ($j) => $j->on('q.created_at', '=', 'p.created_at')->on('q.amount', '=', 'p.amount')
                ->where('q.type', self::TYPE_DEBIT)->on('q.source_id', '<>', 'p.source_id'))
            ->orderByDesc('p.created_at')->orderByDesc('p.id')->get(['p.source_id as to', 'q.source_id as from']);
        $out = [];
        foreach ($rows as $r) {
            $out[$r->to] ??= (int) $r->from;
        }

        return $out;
    }

    /** Motif saisi, sans le préfixe écrit par le transfert (« Transfert vers X — ») */
    public static function motif(?string $description, bool $transfer): string
    {
        $d = (string) $description;
        if ($transfer) {
            $d = preg_replace('/^Transfert (vers|depuis) .*?( — |$)/u', '', $d, 1);
        }

        return trim($d);
    }
}
