<?php

namespace App\Services\Rates;

use App\Models\AccommodationType;
use App\Models\AddOnItem;
use App\Models\BookingPriceLine;
use App\Models\BookingType;
use App\Models\ConservationArea;
use App\Models\DayVisitRate;
use App\Models\Package;
use App\Models\PackagePrice;
use App\Models\RateCard;
use App\Models\RateRoomType;
use App\Models\StayDuration;
use App\Models\VisitorCategory;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Prices a booking request. Package Tours and Day Visits use the ACTIVE rate
 * card covering the visit (check-in) date; everything else, and any area or
 * date the rate cards don't cover, keeps the existing package/accommodation
 * prices with 6% SST. The result is what gets stored on the booking.
 *
 * Result: method (rate_card | legacy | quote_request | to_confirm), rate_card_id,
 * subtotal, tax, total (floats, 2 dp), tax_label (null = no tax row), lines, notes.
 */
class BookingPricer
{
    public const TYPES = ['package', 'accommodation_only', 'day_trip', 'customised'];

    /** How each booking type is shown to the public (homepage picker and booking form). */
    public const TYPE_INFO = [
        'package' => ['label' => 'Package tour', 'icon' => 'cube', 'desc' => 'Guided programme with set inclusions'],
        'accommodation_only' => ['label' => 'Accommodation only', 'icon' => 'home', 'desc' => 'Stay on site, plan your own days'],
        'day_trip' => ['label' => 'Day visit', 'icon' => 'sun', 'desc' => 'Entry for the day, priced by age group'],
        'customised' => ['label' => 'Customised tour', 'icon' => 'clipboard', 'desc' => 'Build your own itinerary and see an estimated quotation'],
    ];

    /** Wizard booking type => booking_types.code */
    private const TYPE_CODES = ['package' => BookingType::PACKAGE, 'day_trip' => BookingType::DAY_VISIT, 'customised' => BookingType::CUSTOMISED];

    private const LEGACY_SST = 0.06;

    /** Extra validation rules for the rate-card inputs (on top of the booking rules). */
    public static function rules(): array
    {
        return [
            'rate_room_type_id' => 'nullable|integer|exists:rate_room_types,id',
            'pax_single' => 'nullable|integer|min:0|max:20',
            'pax_twin' => 'nullable|integer|min:0|max:20',
            'pax_child' => 'nullable|integer|min:0|max:20',
            'pax_infant' => 'nullable|integer|min:0|max:20',
            'addons' => 'nullable|array',
            'addons.*' => 'nullable|integer|min:0|max:40',
            'visitors' => 'nullable|array',
            'visitors.*' => 'nullable|integer|min:0|max:100',
            // The whole tour is checked by CustomisedTourPricer. No rules on its
            // keys here: a nested rule would make validated() drop the others.
            'tour' => 'nullable|array',
        ];
    }

    /**
     * Fill num_adults / num_children (and a day visit's check-out) from the
     * detailed counts, so availability and the bookings table keep working
     * exactly as before. Call before validating.
     */
    public static function deriveCounts(array $input): array
    {
        $out = [];
        $int = fn ($v) => max(0, (int) $v);

        if (($input['booking_type'] ?? null) === 'package' && ! empty($input['rate_room_type_id'])) {
            $out['num_adults'] = $int($input['pax_single'] ?? 0) + $int($input['pax_twin'] ?? 0);
            $out['num_children'] = $int($input['pax_child'] ?? 0) + $int($input['pax_infant'] ?? 0);
        }

        if (($input['booking_type'] ?? null) === 'day_trip' && is_array($input['visitors'] ?? null)) {
            $codes = VisitorCategory::whereIn('id', array_keys($input['visitors']))->pluck('code', 'id');
            $adults = $children = 0;
            foreach ($input['visitors'] as $id => $n) {
                if (str_starts_with((string) ($codes[$id] ?? ''), 'CHILD')) {
                    $children += $int($n);
                } else {
                    $adults += $int($n);
                }
            }
            $out['num_adults'] = $adults;
            $out['num_children'] = $children;
        }

        // Customised tour: adults (18+) and children from the guest list.
        if (($input['booking_type'] ?? null) === 'customised' && ($counts = TourGuests::counts($input))) {
            $out += $counts;
        }

        if (($input['booking_type'] ?? null) === 'day_trip' && empty($input['check_out_date']) && ! empty($input['check_in_date'])) {
            $out['check_out_date'] = $input['check_in_date'];
        }

        return $out;
    }

    /** Booking types the wizard offers for an area, from area_booking_types. */
    public static function offeredTypes(ConservationArea $area): array
    {
        $codes = $area->bookingTypes->filter(fn ($t) => $t->pivot->is_active)->pluck('code')->all();

        // No booking types set up for this area yet: keep the existing choices.
        $roomsOnly = config('booking.accommodation_only') && $area->accommodationTypes->isNotEmpty();
        if ($codes === []) {
            return $roomsOnly ? ['package', 'accommodation_only', 'day_trip'] : ['package', 'day_trip'];
        }

        $types = [];
        foreach (self::TYPE_CODES as $type => $code) {
            if (in_array($code, $codes, true)) {
                $types[] = $type;
            }
        }
        if ($roomsOnly) {
            array_splice($types, in_array('package', $types, true) ? 1 : 0, 0, ['accommodation_only']);
        }

        return $types;
    }

    /** Rejects a booking type the area doesn't offer (area_booking_types). */
    public static function assertOffered(int $areaId, string $type): void
    {
        $area = ConservationArea::with('bookingTypes', 'accommodationTypes')->find($areaId);
        if ($area && ! in_array($type, self::offeredTypes($area), true)) {
            throw ValidationException::withMessages(['booking_type' => 'That type of booking is not offered at ' . $area->short_name . '.']);
        }
    }

    /** The shared check-out rule: a day visit or a one-day customised tour may end on the day it starts. */
    public static function checkOutRule(?string $type): string
    {
        return in_array($type, ['day_trip', 'customised'], true) ? 'after_or_equal:check_in_date' : 'after:check_in_date';
    }

    /** A customised tour may be children only (age is read from each guest's MyKad / passport). */
    public static function minAdults(?string $type): int
    {
        return $type === 'customised' ? 0 : 1;
    }

    /** Largest number of adults (and of children) one booking may have: customised tours are for groups. */
    public static function maxGuests(?string $type): int
    {
        return $type === 'customised' ? 200 : 20;
    }

    public function price(array $data): array
    {
        $type = $data['booking_type'] ?? (! empty($data['package_id']) ? 'package' : (! empty($data['accommodation_type_id']) ? 'accommodation_only' : 'day_trip'));
        $foreign = self::isForeign($data['contact_nationality'] ?? '');
        $card = RateCard::activeOn($data['check_in_date']);
        $areaId = (int) ($data['conservation_area_id'] ?? 0)
            ?: (int) (Package::find($data['package_id'] ?? 0)?->conservation_area_id ?? 0);

        if ($type === 'customised') {
            // Priced from the area's Customised Tour Rates when the guest built the tour on the form.
            if (is_array($data['tour'] ?? null) && CustomisedTourPricer::offeredIn($card, $areaId)) {
                $tours = app(CustomisedTourPricer::class);

                return $tours->bookingResult($tours->price($data, $card, $areaId));
            }

            return $this->result('quote_request', null, [], ['Our team will price your customised tour and send you a quotation.']);
        }

        if ($type === 'package' && ! empty($data['rate_room_type_id']) && $card
            && PackagePrice::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)->exists()) {
            return $this->packagePrice($data, $card, $areaId, $foreign);
        }

        if ($type === 'day_trip') {
            if ($card && DayVisitRate::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)->exists()) {
                return $this->dayVisitPrice($data, $card, $areaId, $foreign);
            }

            return $this->result('to_confirm', null, [], ['Pricing for day trips is confirmed by our team after review.']);
        }

        return $this->legacyPrice($data, $foreign);
    }

    public static function isForeign(?string $nationality): bool
    {
        return strtolower(trim((string) $nationality)) !== 'malaysian';
    }

    // ------------------------------------------------------------------
    // Package Tours: package_prices for market x room x stay x occupancy

    private function packagePrice(array $data, RateCard $card, int $areaId, bool $foreign): array
    {
        $market = $foreign ? 'INTL' : 'LOCAL';
        $single = (int) ($data['pax_single'] ?? 0);
        $twin = (int) ($data['pax_twin'] ?? 0);
        $kids = (int) ($data['pax_child'] ?? 0);
        $infants = (int) ($data['pax_infant'] ?? 0);

        $room = RateRoomType::where('conservation_area_id', $areaId)->where('is_active', true)->find($data['rate_room_type_id']);
        if (! $room) {
            $this->fail('rate_room_type_id', 'Please choose a room type for this area.');
        }

        $nights = Carbon::parse($data['check_in_date'])->diffInDays(Carbon::parse($data['check_out_date']));
        $stay = StayDuration::where('is_active', true)->where('nights', $nights)->first();
        $offered = PackagePrice::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)
            ->join('stay_durations', 'stay_durations.id', '=', 'package_prices.stay_duration_id')
            ->distinct()->orderBy('stay_durations.nights')->pluck('stay_durations.code')->all();
        if (! $stay || ! in_array($stay->code, $offered, true)) {
            $this->fail('check_out_date', 'Package stays here are ' . implode(', ', $offered) . '. Please choose dates that match one of them.');
        }

        if ($single + $twin < 1) {
            $this->fail('pax_single', 'At least one adult (13 years and above) is needed.');
        }
        if ($single > 0 && ! $room->allow_single) {
            $this->fail('pax_single', "{$room->name} is not sold as a single room.");
        }
        if ($twin > 0 && ! $room->allow_twin) {
            $this->fail('pax_twin', "{$room->name} has no twin-sharing price. Book these guests as single.");
        }
        if ($twin % 2 !== 0) {
            $this->fail('pax_twin', 'Twin sharing is two adults to a room, so enter an even number.');
        }

        $lines = [];
        $labels = ['SINGLE' => 'Adult, single room', 'TWIN' => 'Adult, twin sharing', 'KID' => 'Child 7–12'];
        foreach (['SINGLE' => $single, 'TWIN' => $twin, 'KID' => $kids] as $occupancy => $qty) {
            if ($qty < 1) {
                continue;
            }
            $price = PackagePrice::where([
                'rate_card_id' => $card->id, 'conservation_area_id' => $areaId, 'market' => $market,
                'rate_room_type_id' => $room->id, 'stay_duration_id' => $stay->id, 'occupancy' => $occupancy,
            ])->first();
            if (! $price) {
                $this->fail($occupancy === 'KID' ? 'pax_child' : 'rate_room_type_id',
                    "There is no {$stay->code} price for \"{$labels[$occupancy]}\" in {$room->name}. Please choose another room type.");
            }
            $unit = Money::cents($price->payable());
            // SST and tourism tax are already inside the package price. A manual
            // override replaces the whole price, so its tax share is not known.
            $tax = $price->manual_override_total === null ? Money::cents($price->sst_amount) + Money::cents($price->ttx_amount) : 0;
            $lines[] = [
                'kind' => BookingPriceLine::PACKAGE, 'description' => "{$stay->code} {$room->name} — {$labels[$occupancy]}",
                'market' => $market, 'rate_room_type_id' => $room->id, 'stay_duration_id' => $stay->id,
                'occupancy' => $occupancy, 'qty' => $qty, 'unit' => $unit, 'amount' => $unit * $qty, 'tax' => $tax * $qty,
            ];
        }

        $notes = [];
        if ($infants > 0) {
            $lines[] = [
                'kind' => BookingPriceLine::TO_CONFIRM, 'description' => 'Child 0–6 — price to be confirmed by our team',
                'market' => $market, 'qty' => $infants, 'unit' => null, 'amount' => 0, 'tax' => 0,
            ];
            $notes[] = 'Children aged 0–6 are priced by our team when they confirm the booking.';
        }

        $group = $single + $twin + $kids + $infants;
        foreach ($this->addOnLines($data['addons'] ?? [], $card, $areaId, $foreign, $group, $stay->days) as $line) {
            $lines[] = $line + ['market' => $market];
        }

        $notes[] = 'Package prices include SST and tourism tax.';

        return $this->result('rate_card', $card->id, $lines, $notes, includedTax: true);
    }

    private function addOnLines(array $requested, RateCard $card, int $areaId, bool $foreign, int $group, int $days): array
    {
        $requested = array_filter(array_map('intval', $requested));
        if ($requested === []) {
            return [];
        }

        $items = AddOnItem::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)
            ->where('is_active', true)->whereIn('id', array_keys($requested))->get()->keyBy('id');

        $lines = [];
        foreach ($requested as $id => $qty) {
            $item = $items->get($id) ?? $this->fail("addons.$id", 'That add-on is not offered for these dates.');
            $key = "addons.$id";
            if (in_array($item->unit, ['way', 'trip', 'day'], true)) {
                // Priced for the whole group: ways (1 or 2), one trip, or a number of days.
                $most = match ($item->unit) { 'way' => 2, 'trip' => 1, 'day' => $days };
                if ($qty > $most) {
                    $this->fail($key, match ($item->unit) {
                        'way' => "{$item->name}: choose one way or return (2 ways).",
                        'trip' => "{$item->name} is booked once for the group.",
                        'day' => "{$item->name}: no more than the {$days} days of your stay.",
                    });
                }
                if ($item->unit === 'day' && $item->min_days && $qty < $item->min_days) {
                    $this->fail($key, "{$item->name} is booked for at least {$item->min_days} days.");
                }
                if ($item->max_pax && $group > $item->max_pax) {
                    $this->fail($key, "{$item->name} takes at most {$item->max_pax} guests; your group has {$group}.");
                }
                if ($item->unit !== 'way' && $item->min_pax && $group < $item->min_pax) {
                    $this->fail($key, "{$item->name} needs a group of at least {$item->min_pax} guests.");
                }
            } else {
                if ($qty > $group) {
                    $this->fail($key, "{$item->name}: no more than the {$group} guests in your group.");
                }
                if ($item->min_pax && $qty < $item->min_pax) {
                    $this->fail($key, "{$item->name} needs at least {$item->min_pax} guests.");
                }
                if ($item->max_pax && $qty > $item->max_pax) {
                    $this->fail($key, "{$item->name} takes at most {$item->max_pax} guests.");
                }
            }
            if ($item->min_days && $days < $item->min_days) {
                $this->fail($key, "{$item->name} is only available on stays of {$item->min_days} days or more.");
            }

            $unit = Money::cents($foreign ? $item->non_malaysian_rate : $item->malaysian_rate);
            $lines[] = [
                'kind' => BookingPriceLine::ADDON, 'description' => $item->name . match ($item->unit) { 'way' => ' (per way)', 'trip' => ' (per trip)', 'day' => ' (per day)', default => ' (per guest)' },
                'add_on_item_id' => $item->id, 'qty' => $qty, 'unit' => $unit, 'amount' => $unit * $qty, 'tax' => 0,
            ];
        }

        return $lines;
    }

    // ------------------------------------------------------------------
    // Day Visit: day_visit_rates by area, visitor category and residency

    private function dayVisitPrice(array $data, RateCard $card, int $areaId, bool $foreign): array
    {
        $counts = array_filter(array_map('intval', $data['visitors'] ?? []));
        $categories = VisitorCategory::forUsage(VisitorCategory::DAY_VISIT)->where('is_active', true)
            ->orderBy('sort_order')->get()->keyBy('id');

        foreach (array_keys($counts) as $id) {
            if (! $categories->has($id)) {
                $this->fail("visitors.$id", 'Unknown visitor group.');
            }
        }
        $grown = $categories->filter(fn ($c) => ! str_starts_with($c->code, 'CHILD'))->keys()->all();
        if (array_sum(array_intersect_key($counts, array_flip($grown))) < 1) {
            $this->fail('visitors', 'At least one adult, senior or person with accessibility needs is needed.');
        }

        $rates = DayVisitRate::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)->orderBy('id')->get();
        $total = array_sum($counts);
        $lines = [];

        foreach ($rates->groupBy('item_name') as $itemName => $rows) {
            $forAll = $rows->firstWhere('visitor_category_id', null);
            if ($forAll) {
                // One rate for every visitor (e.g. INFAPRO "Visit Nursery").
                $unit = Money::cents($foreign ? $forAll->non_malaysian_rate : $forAll->malaysian_rate);
                $lines[] = ['kind' => BookingPriceLine::DAY_VISIT, 'description' => $itemName, 'qty' => $total, 'unit' => $unit, 'amount' => $unit * $total, 'tax' => 0];
                continue;
            }
            foreach ($categories as $id => $category) {
                $qty = $counts[$id] ?? 0;
                if ($qty < 1) {
                    continue;
                }
                $row = $rows->firstWhere('visitor_category_id', $id)
                    ?? $this->fail("visitors.$id", "There is no {$itemName} rate for {$category->name} here.");
                $unit = Money::cents($foreign ? $row->non_malaysian_rate : $row->malaysian_rate);
                $lines[] = [
                    'kind' => BookingPriceLine::DAY_VISIT, 'description' => "{$itemName} — {$category->name}" . ($unit === 0 ? ' (free)' : ''),
                    'visitor_category_id' => $id, 'qty' => $qty, 'unit' => $unit, 'amount' => $unit * $qty, 'tax' => 0,
                ];
            }
        }

        $market = $foreign ? 'INTL' : 'LOCAL';

        return $this->result('rate_card', $card->id, array_map(fn ($l) => $l + ['market' => $market], $lines), []);
    }

    // ------------------------------------------------------------------
    // Existing pricing (unchanged): package/accommodation price + 6% SST

    private function legacyPrice(array $data, bool $foreign): array
    {
        $nights = Carbon::parse($data['check_in_date'])->diffInDays(Carbon::parse($data['check_out_date']));
        $subtotal = 0;
        $line = null;

        if ($data['package_id'] ?? null) {
            $package = Package::findOrFail($data['package_id']);
            $unit = $foreign && $package->price_per_person_foreigner ? $package->price_per_person_foreigner : $package->price_per_person;
            $subtotal = $unit * $data['num_adults'];
            $line = [$package->name . ' (per adult)', (int) $data['num_adults'], $unit];
        } elseif ($data['accommodation_type_id'] ?? null) {
            $acc = AccommodationType::findOrFail($data['accommodation_type_id']);
            $unit = $foreign && $acc->price_per_night_foreigner ? $acc->price_per_night_foreigner : $acc->price_per_night;
            $subtotal = $unit * max(1, $nights);
            $line = [$acc->name . ' (per night)', max(1, $nights), $unit];
        }

        $tax = $subtotal * self::LEGACY_SST;
        $lines = $line ? [[
            'kind' => BookingPriceLine::LEGACY, 'description' => $line[0], 'qty' => $line[1],
            'unit' => Money::cents($line[2]), 'amount' => Money::cents($subtotal), 'tax' => 0,
        ]] : [];

        return [
            'method' => 'legacy', 'rate_card_id' => null,
            'subtotal' => round($subtotal, 2), 'tax' => round($tax, 2), 'total' => round($subtotal + $tax, 2),
            'tax_label' => 'SST (6%)', 'lines' => $lines, 'notes' => [],
        ];
    }

    // ------------------------------------------------------------------

    private function result(string $method, ?int $cardId, array $lines, array $notes, bool $includedTax = false): array
    {
        $total = array_sum(array_column($lines, 'amount'));
        $tax = array_sum(array_column($lines, 'tax'));

        return [
            'method' => $method, 'rate_card_id' => $cardId,
            'subtotal' => (float) Money::format($total - $tax), 'tax' => (float) Money::format($tax), 'total' => (float) Money::format($total),
            'tax_label' => $includedTax ? 'SST & tourism tax (included)' : null,
            'lines' => $lines, 'notes' => $notes,
        ];
    }

    /** Lines in the shape the quote endpoint and booking_price_lines use. */
    public static function presentLines(array $lines): array
    {
        return array_map(fn ($l) => [
            'description' => $l['description'], 'qty' => $l['qty'],
            'unit_price' => $l['unit'] === null ? null : (float) Money::format($l['unit']),
            'amount' => (float) Money::format($l['amount']),
        ], $lines);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
