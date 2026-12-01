<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Source;
use App\Models\SourcePayment;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mouvements des soldes des sources (paiements versés, ajouts, transferts) et vérification d'un solde.
 * Liste (data) : un transfert = une seule ligne « de → vers » (collapse=1, page Sources) ou la ligne de la source (fiche).
 */
class SourcePaymentController extends Controller
{
    private const TZ = 'Europe/Paris';

    private const INTERNAL = 'Interne : son solde ne bouge pas, aucun mouvement ne s\'y enregistre.';

    public function data(Request $request): JsonResponse
    {
        $collapse = $request->boolean('collapse');
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->input('source_id', '')))));

        $base = DB::table('source_payments as p')->select('p.*')->selectSub(SourcePayment::pairSub('p'), 'pair_id');
        $q = DB::query()->fromSub($base, 'm')->leftJoin('source_payments as o', 'o.id', '=', 'm.pair_id');

        if ($collapse) {
            $q->where(fn ($w) => $w->whereNull('m.pair_id')->orWhere('m.type', SourcePayment::TYPE_DEBIT));
        }
        if ($ids) {
            $q->where(fn ($w) => $collapse ? $w->whereIn('m.source_id', $ids)->orWhereIn('o.source_id', $ids) : $w->whereIn('m.source_id', $ids));
        }
        match ($request->input('kind')) {
            'transfer' => $q->whereNotNull('m.pair_id'),
            'payment' => $q->whereNull('m.pair_id')->where('m.type', SourcePayment::TYPE_DEBIT),
            'credit' => $q->whereNull('m.pair_id')->where('m.type', SourcePayment::TYPE_CREDIT),
            default => null,
        };
        if ($request->filled('search')) {
            $q->where('m.description', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $request->input('search')).'%');
        }
        if ($request->filled('from')) {
            $q->where('m.created_at', '>=', CarbonImmutable::parse($request->input('from'), self::TZ)->startOfDay()->utc());
        }
        if ($request->filled('to')) {
            $q->where('m.created_at', '<=', CarbonImmutable::parse($request->input('to'), self::TZ)->endOfDay()->utc());
        }

        $total = (clone $q)->count();
        // Somme des lignes, quand la vue porte sur une sorte ou sur des sources (revue A1, finition 1) : effet sur le solde
        // (paiement −, ajout +) ; transfert : + reçu, − envoyé par les sources choisies (un transfert entre deux d'entre elles
        // compte 0) ; transferts de la liste sans source : montant passé, sans signe. Sans sorte ni source : pas de somme
        // (signes mêlés).
        $sum = null;
        if ($ids || $request->filled('kind')) {
            $in = implode(',', $ids ?: [0]);
            $plain = "CASE WHEN m.type = 'debit' THEN -m.amount ELSE m.amount END";
            $expr = ! $collapse ? $plain
                : ($ids ? "CASE WHEN m.pair_id IS NULL THEN {$plain} ELSE (CASE WHEN o.source_id IN ({$in}) THEN m.amount ELSE 0 END) - (CASE WHEN m.source_id IN ({$in}) THEN m.amount ELSE 0 END) END"
                    : "CASE WHEN m.pair_id IS NULL THEN {$plain} ELSE m.amount END");
            $sum = round((float) (clone $q)->selectRaw("SUM({$expr}) s")->value('s'), 2);
        }
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        if ($request->input('sort') === 'amount') {
            // Montant tel qu'affiché (revue A9) : paiement négatif ; dans une fiche, transfert envoyé négatif aussi
            $signed = $collapse ? "CASE WHEN m.pair_id IS NULL AND m.type = 'debit' THEN -m.amount ELSE m.amount END" : "CASE WHEN m.type = 'debit' THEN -m.amount ELSE m.amount END";
            $q->orderByRaw("{$signed} {$dir}")->orderByDesc('m.created_at')->orderByDesc('m.id');
        } else {
            $q->orderBy('m.created_at', $dir)->orderBy('m.id', $dir);
        }
        $limit = min(max((int) $request->input('limit', 50), 1), 1000);
        $q->select('m.id', 'm.source_id', 'm.type', 'm.amount', 'm.description', 'm.created_at', 'm.pair_id', 'o.source_id as pair_source_id');
        if (SourcePayment::hasUser()) {
            $q->leftJoin('users as u', 'u.id', '=', 'm.user_id')->addSelect('u.name as by');
        }
        // Pages (ListPager de la page) : offset = (page − 1) × lignes par page
        $rows = $q->offset(max((int) $request->input('offset', 0), 0))->limit($limit)->get();

        $sources = Source::get(['id', 'name', 'color'])->keyBy('id');
        $src = fn ($id) => $id && isset($sources[$id]) ? ['id' => (int) $id, 'name' => $sources[$id]->name, 'color' => $sources[$id]->color] : null;

        return response()->json([
            'total' => $total,
            'sum' => $sum,
            'items' => $rows->map(fn ($r) => [
                'id' => (int) $r->id,
                'at' => CarbonImmutable::parse($r->created_at, 'UTC')->toIso8601ZuluString(),
                'source' => $src($r->source_id),
                'other' => $src($r->pair_source_id),
                'kind' => $r->pair_id ? 'transfer' : ($r->type === SourcePayment::TYPE_DEBIT ? 'payment' : 'credit'),
                'type' => $r->type,
                'amount' => (float) $r->amount,
                'motif' => SourcePayment::motif($r->description, (bool) $r->pair_id),
                'by' => $r->by ?? null,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_id' => 'required|exists:sources,id',
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'type' => 'required|in:credit,debit',
            'description' => 'nullable|string|max:255',
        ], $this->messages());
        // Interne : son solde ne bouge pas (réponse S2) ; un mouvement le ferait bouger et entrer au total (revue A8, finition 1)
        abort_if((int) $validated['source_id'] === SourcePayment::INTERNAL_SOURCE_ID, 422, self::INTERNAL);

        $payment = DB::transaction(function () use ($validated, $request) {
            $source = Source::lockForUpdate()->findOrFail($validated['source_id']);
            $delta = $validated['type'] === SourcePayment::TYPE_CREDIT ? $validated['amount'] : -$validated['amount'];
            $source->solde = (float) $source->solde + $delta;
            $source->save();

            return SourcePayment::create([
                'source_id' => $validated['source_id'],
                'amount' => $validated['amount'],
                'type' => $validated['type'],
                'description' => $validated['description'] ?? null,
            ] + $this->author($request));
        });

        return response()->json(['id' => $payment->id, 'new_solde' => (float) Source::find($validated['source_id'])->solde]);
    }

    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_source_id' => 'required|exists:sources,id',
            'to_source_id' => 'required|exists:sources,id|different:from_source_id',
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'description' => 'nullable|string|max:255',
        ], $this->messages() + ['to_source_id.different' => 'Choisir une autre source que celle de départ.']);
        abort_if(in_array(SourcePayment::INTERNAL_SOURCE_ID, [(int) $validated['from_source_id'], (int) $validated['to_source_id']], true), 422, self::INTERNAL);

        $result = DB::transaction(function () use ($validated, $request) {
            $from = Source::lockForUpdate()->findOrFail($validated['from_source_id']);
            $to = Source::lockForUpdate()->findOrFail($validated['to_source_id']);
            $amount = $validated['amount'];
            $motif = $validated['description'] ?? null;
            $at = now();

            $from->solde = (float) $from->solde - $amount;
            $from->save();
            $to->solde = (float) $to->solde + $amount;
            $to->save();

            foreach ([[$from, SourcePayment::TYPE_DEBIT, $this->transferText('vers', $to->name, $motif)], [$to, SourcePayment::TYPE_CREDIT, $this->transferText('depuis', $from->name, $motif)]] as [$s, $type, $text]) {
                $p = new SourcePayment(['source_id' => $s->id, 'amount' => $amount, 'type' => $type, 'description' => $text] + $this->author($request));
                $p->created_at = $at;
                $p->updated_at = $at;
                $p->save();
            }

            return ['from_solde' => (float) $from->solde, 'to_solde' => (float) $to->solde];
        });

        return response()->json($result);
    }

    /** Motif d'un mouvement (le seul champ modifiable) ; pour un transfert, les deux lignes, préfixe gardé */
    public function updateMotif(Request $request, SourcePayment $payment): JsonResponse
    {
        $validated = $request->validate(['description' => 'nullable|string|max:255']);
        $motif = trim((string) ($validated['description'] ?? '')) ?: null;
        $pairId = DB::table('source_payments as p')->where('p.id', $payment->id)->select(['p.id'])->selectSub(SourcePayment::pairSub('p'), 'pair_id')->first()?->pair_id;

        DB::transaction(function () use ($payment, $pairId, $motif) {
            if (! $pairId) {
                $payment->update(['description' => $motif]);

                return;
            }
            $pair = SourcePayment::findOrFail($pairId);
            [$debit, $credit] = $payment->type === SourcePayment::TYPE_DEBIT ? [$payment, $pair] : [$pair, $payment];
            $names = Source::whereIn('id', [$debit->source_id, $credit->source_id])->pluck('name', 'id');
            $debit->update(['description' => $this->transferText('vers', $names[$credit->source_id], $motif)]);
            $credit->update(['description' => $this->transferText('depuis', $names[$debit->source_id], $motif)]);
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Vérification du solde : reverse de tous ses appels, + ajouts, + transferts reçus, − transferts envoyés, − paiements
     * versés (mêmes mots et même règle de transfert que la page, revue A2) = solde attendu, comparé au solde enregistré.
     * Source sans reverse fixé (ni par appel ni par minute) : ses appels valorisés sont d'avant le suivi du solde (réponse S2,
     * 118500) ; leur période est rendue pour le dire à côté de l'écart.
     */
    public function recalculatePreview(Source $source): JsonResponse
    {
        abort_if($source->id === SourcePayment::INTERNAL_SOURCE_ID, 422, 'Interne est exclue du calcul du reverse : son solde ne se vérifie pas.');
        set_time_limit(300);
        $x = $this->sums($source);
        $expected = $this->expected($x);
        $current = round((float) $source->solde, 2);
        $difference = round($expected - $current, 2);
        $period = null;
        if (abs($difference) >= 0.01 && $source->payout_call === null && $source->payout_minute === null) {
            $r = Call::where('source_id', $source->id)->where('payout_source', '>', 0)->selectRaw('MIN(called_at) a, MAX(called_at) b')->first();
            $period = $r?->a ? ['from' => CarbonImmutable::parse($r->a, 'UTC')->toIso8601ZuluString(), 'to' => CarbonImmutable::parse($r->b, 'UTC')->toIso8601ZuluString()] : null;
        }

        return response()->json([
            'source_id' => $source->id,
            'reverse' => round($x['reverse'], 2),
            'credits' => round($x['credits'], 2),
            'transfers_in' => round($x['in'], 2),
            'transfers_out' => round($x['out'], 2),
            'payments' => round($x['payments'], 2),
            'expected_solde' => $expected,
            'current_solde' => $current,
            'difference' => $difference,
            'matches' => abs($difference) < 0.01,
            'untracked_period' => $period,
        ]);
    }

    public function syncSolde(Source $source): JsonResponse
    {
        abort_if($source->id === SourcePayment::INTERNAL_SOURCE_ID, 422, 'Interne est exclue du calcul du reverse : son solde ne se remplace pas.');
        set_time_limit(300);
        $source->solde = $this->expected($this->sums($source));
        $source->save();

        return response()->json(['source_id' => $source->id, 'new_solde' => (float) $source->solde]);
    }

    private function expected(array $x): float
    {
        return round($x['reverse'] + $x['credits'] + $x['in'] - $x['out'] - $x['payments'], 2);
    }

    /** Reverse de tous les appels de la source (calls.source_id, sans les appels de test) ; mouvements par sorte */
    private function sums(Source $source): array
    {
        $m = DB::query()->fromSub(DB::table('source_payments as p')->where('p.source_id', $source->id)->select('p.type', 'p.amount')->selectSub(SourcePayment::pairSub('p'), 'pair_id'), 'm')
            ->selectRaw("SUM(CASE WHEN pair_id IS NULL AND type = 'credit' THEN amount ELSE 0 END) credits, SUM(CASE WHEN pair_id IS NOT NULL AND type = 'credit' THEN amount ELSE 0 END) tin, SUM(CASE WHEN pair_id IS NOT NULL AND type = 'debit' THEN amount ELSE 0 END) tout, SUM(CASE WHEN pair_id IS NULL AND type = 'debit' THEN amount ELSE 0 END) payments")
            ->first();

        return [
            'reverse' => (float) Call::where('source_id', $source->id)->sum('payout_source'),
            'credits' => (float) $m->credits,
            'in' => (float) $m->tin,
            'out' => (float) $m->tout,
            'payments' => (float) $m->payments,
        ];
    }

    private function transferText(string $dir, string $name, ?string $motif): string
    {
        // Motif jusqu'à 255 caractères (longueur de la colonne, borne de l'ancien code) : le texte préfixé est coupé à 255
        return mb_substr("Transfert {$dir} {$name}".($motif ? " — {$motif}" : ''), 0, 255);
    }

    private function author(Request $request): array
    {
        return SourcePayment::hasUser() ? ['user_id' => $request->user()?->id] : [];
    }

    private function messages(): array
    {
        return [
            'amount.required' => 'Saisir un montant.',
            'amount.numeric' => 'Montant : un nombre, par exemple 80000 ou 1710,50.',
            'amount.min' => 'Le montant doit être positif.',
            'source_id.required' => 'Choisir une source.',
            'to_source_id.required' => 'Choisir la source qui reçoit.',
        ];
    }
}
