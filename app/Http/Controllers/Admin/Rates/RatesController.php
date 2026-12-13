<?php

namespace App\Http\Controllers\Admin\Rates;

use App\Http\Controllers\Controller;
use App\Models\ConservationArea;
use App\Models\RateCard;
use App\Services\Rates\RateChangeLogger;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Shared behaviour of the Visitor Rates screens: every screen works on one
 * selected rate card (default: the ACTIVE one). DRAFT cards are editable;
 * an ACTIVE card only by a super admin who ticks the confirmation; ARCHIVED
 * cards never.
 */
abstract class RatesController extends Controller
{
    public function __construct(protected RateChangeLogger $logger)
    {
    }

    /** The card chosen with ?card= (or a form's hidden "card" field), else the last one chosen, else the ACTIVE card. */
    protected function card(Request $request): RateCard
    {
        if ($request->filled('card') && ($card = RateCard::find($request->input('card')))) {
            session(['rates.card_id' => $card->id]);

            return $card;
        }

        $card = RateCard::find(session('rates.card_id'))
            ?? RateCard::where('status', RateCard::ACTIVE)->orderByDesc('valid_from')->first()
            ?? RateCard::orderByDesc('id')->first();

        if (! $card) {
            throw new HttpResponseException(redirect()->route('admin.rates.cards.index')
                ->with('error', 'Create a rate card first.'));
        }

        return $card;
    }

    protected function canEdit(Request $request, RateCard $card): bool
    {
        return $card->status === RateCard::DRAFT
            || ($card->status === RateCard::ACTIVE && $request->user()->can('rates.approve'));
    }

    /** Stop unless the card may be changed by this user (see class comment). */
    protected function authorizeEdit(Request $request, RateCard $card): void
    {
        if (! $this->canEdit($request, $card)) {
            throw new HttpResponseException(back()->with('error',
                "\"{$card->name}\" is {$card->status} and read-only. Clone it to a draft card to make changes."));
        }

        if ($card->status === RateCard::ACTIVE && ! $request->boolean('confirm_active')) {
            throw ValidationException::withMessages([
                'confirm_active' => 'This card is ACTIVE. Tick "I understand this changes live prices" to save.',
            ]);
        }
    }

    protected function areas(): Collection
    {
        return ConservationArea::orderBy('sort_order')->orderBy('name')->get(['id', 'code', 'name', 'short_name']);
    }

    /** The area chosen with ?area=, else the first in $candidates. */
    protected function area(Request $request, Collection $candidates): ?ConservationArea
    {
        return $candidates->firstWhere('id', (int) $request->input('area')) ?? $candidates->first();
    }

    /** Shared view data for the card picker and read-only state. */
    protected function viewData(Request $request, RateCard $card, array $data = []): array
    {
        return $data + [
            'card' => $card,
            'cards' => RateCard::orderByDesc('valid_from')->orderByDesc('id')->get(['id', 'name', 'status']),
            'editable' => $this->canEdit($request, $card),
        ];
    }
}
