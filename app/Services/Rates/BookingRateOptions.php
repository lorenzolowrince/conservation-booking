<?php

namespace App\Services\Rates;

use App\Models\AddOnItem;
use App\Models\CustomisedVisitorType;
use App\Models\DayVisitRate;
use App\Models\PackagePrice;
use App\Models\RateCard;
use App\Models\VisitorCategory;
use App\Support\CustomisedTour;

/**
 * What the booking forms need to show rate-card choices: the ACTIVE cards
 * still in force, and for each one the areas it prices, the package stays,
 * per-person prices (for display) and add-ons. The server re-prices every
 * request with BookingPricer; nothing here is trusted on submit.
 */
class BookingRateOptions
{
    public function forWizard(): array
    {
        $cards = RateCard::where('status', RateCard::ACTIVE)
            ->whereDate('valid_to', '>=', now()->toDateString())
            ->orderBy('valid_from')->get();

        return [
            'cards' => $cards->map(fn (RateCard $card) => $this->card($card))->values()->all(),
            'visitorCategories' => VisitorCategory::forUsage(VisitorCategory::DAY_VISIT)->where('is_active', true)
                ->orderBy('sort_order')->get()
                ->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'min' => $c->age_min, 'max' => $c->age_max])
                ->all(),
            // Customised tours: CAT A-F and the visitor types (docs/customised-tours.md).
            'customisedCategories' => VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->get()
                ->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'market' => $c->market])->all(),
            'visitorTypes' => CustomisedVisitorType::active()->get(['id', 'code', 'name'])->toArray(),
            'paxPerGuide' => CustomisedTour::PAX_PER_GUIDE,
            // The guest list: category by age and Local / International (TourGuests).
            'guestBands' => CustomisedTour::AGE_BANDS,
            'adultAge' => CustomisedTour::ADULT_AGE,
            'maxGuests' => TourGuests::MAX,
            'documentMaxKb' => \App\Services\GuestDocuments::maxKb(),
        ];
    }

    private function card(RateCard $card): array
    {
        $prices = PackagePrice::where('rate_card_id', $card->id)->with('stayDuration')->get();

        $packages = [];
        foreach ($prices as $p) {
            $stay = $p->stayDuration;
            $packages[$p->conservation_area_id]['stays'][$stay->nights] = $stay->code;
            $packages[$p->conservation_area_id]['prices'][$p->rate_room_type_id][$stay->code][$p->market][$p->occupancy] = (float) $p->payable();
        }
        foreach ($packages as &$area) {
            ksort($area['stays']);
        }

        $addOns = AddOnItem::where('rate_card_id', $card->id)->where('is_active', true)->orderBy('id')->get()
            ->groupBy('conservation_area_id')
            ->map(fn ($items) => $items->map(fn (AddOnItem $a) => [
                'id' => $a->id, 'name' => $a->name, 'unit' => $a->unit,
                'my' => (float) $a->malaysian_rate, 'intl' => (float) $a->non_malaysian_rate,
                'minPax' => $a->min_pax, 'maxPax' => $a->max_pax, 'minDays' => $a->min_days,
            ])->values());

        $dayVisit = DayVisitRate::where('rate_card_id', $card->id)->orderBy('id')->get()
            ->groupBy('conservation_area_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => [
                'item' => $r->item_name, 'category' => $r->visitor_category_id,
                'my' => (float) $r->malaysian_rate, 'intl' => (float) $r->non_malaysian_rate,
            ])->values());

        return [
            'id' => $card->id,
            'from' => $card->valid_from->toDateString(),
            'to' => $card->valid_to->toDateString(),
            'packages' => $packages,
            'addOns' => $addOns,
            'dayVisit' => $dayVisit,
            'customised' => CustomisedTourPricer::formOptions($card),
            'charges' => ['admin' => (float) $card->admin_charge_pct, 'sst' => (float) $card->sst_pct, 'ttx' => (float) $card->ttx_per_night_intl],
        ];
    }
}
