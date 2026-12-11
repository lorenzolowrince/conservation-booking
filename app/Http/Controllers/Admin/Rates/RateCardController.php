<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Models\Quotation;
use App\Models\RateCard;
use App\Models\RateChangeLog;
use App\Services\Rates\RateCardCloner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** D1: rate cards (list, new, clone, activate, delete draft) and the change log. */
class RateCardController extends RatesController
{
    public function index(Request $request)
    {
        $cards = RateCard::with('approver:id,name', 'clonedFrom:id,name')->orderByDesc('valid_from')->orderByDesc('id')->get();
        $selected = $cards->firstWhere('id', (int) $request->input('card'))
            ?? $cards->firstWhere('id', (int) session('rates.card_id'))
            ?? $cards->firstWhere('status', RateCard::ACTIVE)
            ?? $cards->first();

        $log = RateChangeLog::with('user:id,name')
            ->where(fn ($q) => $q->where('rate_card_id', $selected?->id)->orWhereNull('rate_card_id'))
            ->orderByDesc('id')->limit(100)->get();

        return view('admin.rates.cards', compact('cards', 'selected', 'log'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->cardRules());
        $card = RateCard::create($data + ['status' => RateCard::DRAFT]);
        $this->logger->created($card->id, $card, 'New empty card');
        session(['rates.card_id' => $card->id]);

        return redirect()->route('admin.rates.cards.index')->with('success', "Draft card \"{$card->name}\" created.");
    }

    public function clone(Request $request, RateCard $rateCard, RateCardCloner $cloner)
    {
        $data = $request->validate($this->cardRules() + [
            'increase_pct' => ['nullable', 'numeric', 'min:-50', 'max:100', 'decimal:0,2'],
        ]);
        $pct = $data['increase_pct'] ?? 0;
        unset($data['increase_pct']);

        $card = $cloner->clone($rateCard, $data, $pct);
        session(['rates.card_id' => $card->id]);

        return redirect()->route('admin.rates.cards.index')
            ->with('success', "Draft card \"{$card->name}\" created from \"{$rateCard->name}\"".((float) $pct ? " with rates changed by {$pct}%." : '.'));
    }

    /** Make the card ACTIVE; any ACTIVE card whose validity overlaps becomes ARCHIVED. */
    public function activate(Request $request, RateCard $rateCard)
    {
        $request->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm activation.']);

        if ($rateCard->status === RateCard::ACTIVE) {
            return back()->with('error', 'This card is already ACTIVE.');
        }

        $archived = DB::transaction(function () use ($rateCard) {
            $overlapping = RateCard::where('status', RateCard::ACTIVE)
                ->whereKeyNot($rateCard->id)
                ->whereDate('valid_from', '<=', $rateCard->valid_to)
                ->whereDate('valid_to', '>=', $rateCard->valid_from)
                ->get();

            foreach ($overlapping as $old) {
                $this->logger->update($old->id, $old, ['status' => RateCard::ARCHIVED]);
            }

            $this->logger->update($rateCard->id, $rateCard, [
                'status' => RateCard::ACTIVE,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            return $overlapping->pluck('name');
        });

        $msg = "\"{$rateCard->name}\" is now ACTIVE.";
        if ($archived->isNotEmpty()) {
            $msg .= ' Archived: '.$archived->implode(', ').'.';
        }

        return redirect()->route('admin.rates.cards.index', ['card' => $rateCard->id])->with('success', $msg);
    }

    /** Only drafts can be deleted; their rate rows go with them (cascade). */
    public function destroy(Request $request, RateCard $rateCard)
    {
        if ($rateCard->status !== RateCard::DRAFT) {
            return back()->with('error', 'Only DRAFT cards can be deleted.');
        }
        if (Quotation::where('rate_card_id', $rateCard->id)->exists()) {
            return back()->with('error', 'Quotations use this card, so it cannot be deleted.');
        }

        $this->logger->deleted($rateCard->id, $rateCard, $rateCard->name);
        $rateCard->delete();
        session()->forget('rates.card_id');

        return redirect()->route('admin.rates.cards.index')->with('success', "Draft \"{$rateCard->name}\" deleted.");
    }

    private function cardRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
        ];
    }
}
