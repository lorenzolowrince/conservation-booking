<?php

namespace App\Services\Rates;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\CustomisedItem;
use App\Models\CustomisedVisitorType;
use App\Models\Quotation;
use App\Models\RateCard;
use App\Models\VisitorCategory;
use App\Support\CustomisedTour;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prices a customised tour built on the booking form (docs/customised-tours.md),
 * from the area's Customised Tour Rates on the ACTIVE card for the arrival
 * date, for the group's visitor category (CAT A-F). Totals follow the
 * quotation sheet (QuotationCalculator): admin charge, SST, and tourism tax
 * for foreign categories. The booking keeps the result as price lines and a
 * quotation, so staff can adjust it later.
 *
 * The tour, as sent by the form (all ids are customised_items ids):
 *   visitor_type_id, visitor_category_id, group_name,
 *   accommodation_item_id + units (rooms or houses), extras[id] = units a night,
 *   meals[day] = [B, L, D, TEA] or [OWN], guide_item_id, items[id] = quantity.
 */
class CustomisedTourPricer
{
    public function __construct(private QuotationCalculator $calculator)
    {
    }

    /** Whether the area has customised-tour items on this card. */
    public static function offeredIn(?RateCard $card, int $areaId): bool
    {
        return $card && CustomisedItem::where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)
            ->where('is_active', true)->where('is_public', true)->exists();
    }

    /**
     * @return array{lines: list<array>, totals: array, config: array, category: VisitorCategory, card: RateCard,
     *               nights: int, days: int, pax: int, guides: int, visitor_type: CustomisedVisitorType}
     */
    public function price(array $data, RateCard $card, int $areaId): array
    {
        $tour = is_array($data['tour'] ?? null) ? $data['tour'] : [];
        $checkIn = Carbon::parse($data['check_in_date'])->startOfDay();
        $nights = max(0, (int) $checkIn->diffInDays(Carbon::parse($data['check_out_date'])->startOfDay()));
        $days = $nights + 1;
        $pax = (int) ($data['num_adults'] ?? 0) + (int) ($data['num_children'] ?? 0);
        $guides = CustomisedTour::guidesFor($pax);

        $type = CustomisedVisitorType::active()->find((int) ($tour['visitor_type_id'] ?? 0))
            ?? $this->fail('tour.visitor_type_id', 'Please choose the visitor type.');
        $category = VisitorCategory::forUsage(VisitorCategory::CUSTOMISED)->find((int) ($tour['visitor_category_id'] ?? 0))
            ?? $this->fail('tour.visitor_category_id', 'Please choose the visitor category.');
        if ($pax < 1) {
            $this->fail('num_adults', 'Add at least one visitor.');
        }

        $items = CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)
            ->where('is_active', true)->where('is_public', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (CustomisedItem $i) => $i->customised_visitor_type_id === null || (int) $i->customised_visitor_type_id === $type->id)
            ->keyBy('id');
        $rate = fn (CustomisedItem $i) => $i->rates->firstWhere('visitor_category_id', $category->id)?->rate;
        $offered = $items->filter(fn ($i) => $rate($i) !== null);

        // An item the guest asked for must be offered to their visitor type and category.
        $pick = function ($id, string $field, array $categories) use ($items, $offered, $category) {
            $item = $items->get((int) $id);
            if (! $item || ! in_array($item->category, $categories, true)) {
                $this->fail($field, 'That choice is not available here. Please choose again.');
            }
            if (! $offered->has($item->id)) {
                $this->fail($field, "{$item->name} is not offered to {$category->name}.");
            }

            return $item;
        };

        $lines = [];
        $add = function (CustomisedItem $item, int $qty, string $detail = '') use (&$lines, $rate) {
            if ($qty > 0) {
                $lines[] = ['item' => $item, 'qty' => $qty, 'rate' => $rate($item), 'detail' => $detail];
            }
        };
        $qtyFor = fn (CustomisedItem $i, int $chosen = 0) => match ($i->charge_basis) {
            'PER_PERSON' => $pax,
            'PER_PERSON_NIGHT' => $pax * $nights,
            'PER_PERSON_DAY' => $pax * $days,
            'PER_UNIT_NIGHT' => $chosen * $nights,
            'PER_GUIDE_DAY' => $guides * $days,
            default => $chosen,
        };
        $plural = fn (int $n, string $word) => $n.' '.($n === 1 ? $word : $word.'s');
        $config = [
            'group_name' => mb_substr(trim((string) ($tour['group_name'] ?? '')), 0, 120) ?: null,
            'visitor_type_id' => $type->id, 'visitor_type' => $type->name,
            'visitor_category_id' => $category->id, 'visitor_category' => $category->name,
            'nights' => $nights, 'days' => $days, 'guides' => $guides,
        ];

        // Accommodation: one type, by room / house or by bed.
        $lodging = null;
        if (! empty($tour['accommodation_item_id'])) {
            $lodging = $pick($tour['accommodation_item_id'], 'tour.accommodation_item_id', ['ACCOMMODATION']);
            if ($nights < 1) {
                $this->fail('tour.accommodation_item_id', 'Accommodation needs at least one night. Choose a check-out date after the arrival date, or no accommodation.');
            }
            $units = (int) ($tour['units'] ?? 0);
            if (in_array($lodging->charge_basis, ['PER_UNIT_NIGHT', 'QUANTITY'], true)) {
                if ($units < 1 || $units > 200) {
                    $this->fail('tour.units', "Enter how many {$this->unitWord($lodging)}s you need (1 to 200).");
                }
                $add($lodging, $qtyFor($lodging, $units), $plural($units, $this->unitWord($lodging)).' × '.$plural($nights, 'night'));
                $config['units'] = $units;
            } else {
                $add($lodging, $qtyFor($lodging), $plural($pax, 'guest').' × '.$plural($nights, 'night'));
            }
            $config['accommodation_item_id'] = $lodging->id;
            $config['accommodation'] = $lodging->name;

            foreach ((array) ($tour['extras'] ?? []) as $id => $qty) {
                if ((int) $qty < 1) {
                    continue;
                }
                $extra = $pick($id, "tour.extras.$id", ['ACCOMMODATION_EXTRA']);
                if ((int) $qty > 200) {
                    $this->fail("tour.extras.$id", "{$extra->name}: 200 at most.");
                }
                $add($extra, $qtyFor($extra, (int) $qty), $plural((int) $qty, 'unit').' × '.$plural($nights, 'night'));
                $config['extras'][$extra->name] = (int) $qty;
            }
        }
        $basic = (bool) $lodging?->basic_lodging;

        // Compulsory fees, charged automatically (the camera fee is chosen below).
        foreach ($offered->where('category', 'COMPULSORY')->where('charge_basis', '!=', 'QUANTITY') as $item) {
            $add($item, $qtyFor($item), match ($item->charge_basis) {
                'PER_PERSON_NIGHT' => $plural($pax, 'guest').' × '.$plural($nights, 'night'),
                'PER_PERSON_DAY' => $plural($pax, 'guest').' × '.$plural($days, 'day'),
                default => $plural($pax, 'guest'),
            });
        }

        // User charges: the hostel & tented camp rate when staying there.
        $userCharge = $offered->where('category', 'USER_CHARGE')->first(fn ($i) => $i->basic_lodging === $basic)
            ?? $offered->where('category', 'USER_CHARGE')->first();
        if ($userCharge) {
            $add($userCharge, $qtyFor($userCharge), $plural($pax, 'guest').' × '.$plural($days, 'day'));
        }

        // Meal plan, day by day. Breakfast, lunch and dinner on the same day are
        // charged as "full meals" when the card has that rate.
        $meals = $offered->where('category', 'MEAL')->keyBy('meal_code');
        $mealDays = [];
        $plan = [];
        foreach ((array) ($tour['meals'] ?? []) as $day => $codes) {
            $day = (int) $day;
            $codes = array_values(array_intersect(['B', 'L', 'D', 'TEA', 'OWN'], array_map('strval', (array) $codes)));
            if ($day < 0 || $day >= $days || $codes === []) {
                continue;
            }
            if (in_array('OWN', $codes, true)) {
                if (! $basic) {
                    $this->fail("tour.meals.$day", 'Own food arrangement is only for groups staying in the hostel or tented camp.');
                }
                $plan[$day] = ['OWN'];

                continue;
            }
            if ($meals->has('FULL') && ! array_diff(['B', 'L', 'D'], $codes)) {
                $codes = array_values(array_diff($codes, ['B', 'L', 'D']));
                array_unshift($codes, 'FULL');
            }
            foreach ($codes as $code) {
                if (! $meals->has($code)) {
                    $this->fail("tour.meals.$day", CustomisedTour::MEALS[$code].' is not offered to '.$category->name.'.');
                }
                $mealDays[$code] = ($mealDays[$code] ?? 0) + 1;
            }
            $plan[$day] = $codes;
        }
        foreach (['FULL', 'B', 'L', 'D', 'TEA'] as $code) {
            if (! empty($mealDays[$code])) {
                $add($meals[$code], $pax * $mealDays[$code], $plural($pax, 'guest').' × '.$plural($mealDays[$code], 'day'));
            }
        }
        ksort($plan);
        $config['meals'] = $plan;

        // Guides: one for every six guests, for each day.
        $guideItems = $offered->where('category', 'GUIDE');
        if ($guideItems->isNotEmpty()) {
            $guide = $pick($tour['guide_item_id'] ?? 0, 'tour.guide_item_id', ['GUIDE']);
            $add($guide, $qtyFor($guide), $plural($guides, 'guide').' × '.$plural($days, 'day'));
            $config['guide'] = $guide->name;
        }

        // Transport, activities, services, facilities and other chosen quantities.
        foreach ((array) ($tour['items'] ?? []) as $id => $qty) {
            $qty = (int) $qty;
            if ($qty < 1) {
                continue;
            }
            $item = $pick($id, "tour.items.$id", ['COMPULSORY', 'TRANSPORT', 'ACTIVITY', 'SERVICE', 'FACILITY']);
            if ($item->charge_basis !== 'QUANTITY') {
                $this->fail("tour.items.$id", "{$item->name} is worked out automatically.");
            }
            if ($qty > 999) {
                $this->fail("tour.items.$id", "{$item->name}: 999 at most.");
            }
            $add($item, $qty, $plural($qty, $this->unitWord($item)));
            $config['items'][$item->name] = $qty;
        }

        if ($lines === []) {
            $this->fail('tour', 'Choose at least one item for your tour.');
        }

        $totals = $this->calculator->calculate(
            array_map(fn ($l) => ['qty' => $l['qty'], 'rate' => $l['rate']], $lines),
            0, $card->admin_charge_pct, $card->sst_pct, $card->ttx_per_night_intl, $nights, $pax, $category->market === 'INTL', 0,
        );

        return compact('lines', 'totals', 'config', 'category', 'card', 'nights', 'days', 'pax', 'guides') + ['visitor_type' => $type];
    }

    /** The priced tour in the shape BookingPricer returns. */
    public function bookingResult(array $priced): array
    {
        $market = $priced['category']->market === 'INTL' ? 'INTL' : 'LOCAL';
        $lines = [];
        foreach ($priced['lines'] as $i => $l) {
            $unit = Money::cents($l['rate']);
            $lines[] = [
                'kind' => 'CUSTOMISED', 'description' => $l['item']->name.($l['detail'] ? " ({$l['detail']})" : ''),
                'market' => $market, 'visitor_category_id' => $priced['category']->id,
                'qty' => $l['qty'], 'unit' => $unit, 'amount' => Money::cents($priced['totals']['lines'][$i]), 'tax' => 0,
            ];
        }
        $t = $priced['totals'];
        $card = $priced['card'];
        $charge = fn (string $kind, string $label, string $amount, bool $tax = false) => [
            'kind' => $kind, 'description' => $label, 'market' => $market, 'qty' => 1,
            'unit' => Money::cents($amount), 'amount' => Money::cents($amount), 'tax' => $tax ? Money::cents($amount) : 0,
        ];
        if (Money::cents($t['admin_charge']) > 0) {
            $lines[] = $charge('CHARGE', 'Admin charge ('.(float) $card->admin_charge_pct.'%)', $t['admin_charge'], false);
        }
        // SST and tourism tax are added on top: the booking's tax, not price lines.
        $tax = Money::cents($t['sst_amount']) + Money::cents($t['ttx_amount']);

        return [
            'method' => 'rate_card', 'rate_card_id' => $card->id,
            'subtotal' => (float) Money::format(Money::cents($t['total']) - $tax), 'tax' => (float) Money::format($tax), 'total' => (float) $t['total'],
            'tax_label' => 'SST ('.(float) $card->sst_pct.'%)'.(Money::cents($t['ttx_amount']) > 0 ? ' & tourism tax' : ''),
            'lines' => $lines,
            'notes' => [
                'This is an estimate from the customised tour rates for '.$priced['category']->name.'. Our team checks every request and confirms the final quotation with you.',
                'Guides: '.$priced['guides'].' (one for every '.CustomisedTour::PAX_PER_GUIDE.' guests).',
            ],
            'customised' => $priced,
            'tour_config' => $priced['config'],
        ];
    }

    /** The quotation for a customised-tour booking: numbered, with the same lines and totals. */
    public function createQuotation(Booking $booking, array $priced): Quotation
    {
        $t = $priced['totals'];
        $quotation = new Quotation([
            'rate_card_id' => $priced['card']->id,
            'conservation_area_id' => $booking->conservation_area_id,
            'booking_id' => $booking->id,
            'client_name' => $priced['config']['group_name'] ?? $booking->contact_name,
            'contact_name' => $booking->contact_name,
            'contact_phone' => $booking->contact_phone,
            'contact_email' => $booking->contact_email,
            'arrival_date' => $booking->check_in_date,
            'departure_date' => $booking->check_out_date,
            'nights' => $priced['nights'],
            'visitor_type' => $priced['visitor_type']->name,
            'visitor_category_id' => $priced['category']->id,
            'adults' => $booking->num_adults,
            'children' => $booking->num_children,
            'guides' => $priced['guides'],
            'subtotal' => $t['subtotal'],
            'discount_amount' => '0.00',
            'admin_charge_pct' => $priced['card']->admin_charge_pct,
            'admin_charge' => $t['admin_charge'],
            'total_before_sst' => $t['total_before_sst'],
            'sst_pct' => $priced['card']->sst_pct,
            'sst_amount' => $t['sst_amount'],
            'ttx_amount' => $t['ttx_amount'],
            'total' => $t['total'],
            'deposit' => '0.00',
            'balance' => $t['balance'],
            'notes' => "From booking {$booking->booking_ref} (customised tour built online).",
        ]);
        $quotation->quotation_no = Quotation::nextNumber((int) Carbon::parse($booking->check_in_date)->year);
        $quotation->save();

        foreach ($priced['lines'] as $i => $l) {
            $quotation->lines()->create([
                'customised_item_id' => $l['item']->id,
                'section' => $l['item']->section,
                'description' => $l['item']->name,
                'unit' => $l['item']->unit,
                'qty' => $l['qty'],
                'rate' => $l['rate'],
                'amount' => $t['lines'][$i],
                'sort_order' => $i,
            ]);
        }

        return $quotation;
    }

    /**
     * After staff change a quotation, give its customised-tour booking the same
     * lines and total, while nothing has been paid. Returns false when the
     * booking was left as it was.
     */
    public function syncBooking(Quotation $quotation): bool
    {
        $booking = $quotation->booking;
        if (! $booking || $booking->booking_type !== 'customised' || $booking->payment_status !== 'unpaid'
            || ! in_array($booking->status, Booking::ACTIVE_STATUSES, true)) {
            return false;
        }

        $quotation->loadMissing('lines', 'visitorCategory');
        $market = $quotation->visitorCategory?->market === 'INTL' ? 'INTL' : 'LOCAL';
        $lines = [];
        foreach ($quotation->lines as $l) {
            $whole = Money::cents($l->qty) % 100 === 0;
            $lines[] = ['CUSTOMISED', $l->description.($whole ? '' : " ({$l->qty} × {$l->rate})"), $whole ? (int) $l->qty : 1, $whole ? $l->rate : $l->amount, $l->amount, '0.00'];
        }
        if (Money::cents($quotation->discount_amount) > 0) {
            $d = '-'.Money::format(Money::cents($quotation->discount_amount));
            $lines[] = ['CHARGE', 'Discount'.($quotation->discount_reference ? " ({$quotation->discount_reference})" : ''), 1, $d, $d, '0.00'];
        }
        if (Money::cents($quotation->admin_charge) > 0) {
            $lines[] = ['CHARGE', 'Admin charge ('.(float) $quotation->admin_charge_pct.'%)', 1, $quotation->admin_charge, $quotation->admin_charge, '0.00'];
        }

        $tax = Money::cents($quotation->sst_amount) + Money::cents($quotation->ttx_amount);
        $old = $booking->only(['subtotal', 'tax', 'total_amount']);
        DB::transaction(function () use ($booking, $quotation, $lines, $tax, $market) {
            $booking->priceLines()->delete();
            foreach ($lines as $i => [$kind, $description, $qty, $unit, $amount, $included]) {
                $booking->priceLines()->create([
                    'rate_card_id' => $quotation->rate_card_id, 'kind' => $kind, 'description' => mb_substr($description, 0, 255),
                    'market' => $market, 'visitor_category_id' => $quotation->visitor_category_id,
                    'qty' => $qty, 'unit_price' => $unit, 'amount' => $amount, 'included_tax' => $included, 'sort_order' => $i,
                ]);
            }
            $booking->update([
                'subtotal' => Money::format(Money::cents($quotation->total) - $tax),
                'tax' => Money::format($tax),
                'total_amount' => $quotation->total,
            ]);
        });

        ActivityLog::record(ActivityLog::ACTION_BOOKING_UPDATED, $booking,
            "Booking {$booking->booking_ref} price updated from quotation {$quotation->quotation_no}.",
            changes: ['old' => $old, 'new' => $booking->only(['subtotal', 'tax', 'total_amount'])]);

        return true;
    }

    /** Items for the booking form, per area, for one card. */
    public static function formOptions(RateCard $card): Collection
    {
        return CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('is_active', true)->where('is_public', true)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->groupBy('conservation_area_id')
            ->map(fn ($items) => $items->map(fn (CustomisedItem $i) => [
                'id' => $i->id, 'name' => $i->name, 'section' => $i->section, 'category' => $i->category,
                'basis' => $i->charge_basis, 'meal' => $i->meal_code, 'basic' => $i->basic_lodging,
                'type' => $i->customised_visitor_type_id, 'unit' => $i->unit,
                'rates' => $i->rates->mapWithKeys(fn ($r) => [$r->visitor_category_id => (float) $r->rate]),
            ])->values());
    }

    private function unitWord(CustomisedItem $item): string
    {
        if (str_contains(strtolower($item->name), 'camera')) {
            return 'camera';
        }
        $first = strtolower(explode('-', $item->unit)[0]);

        return match ($first) {
            'house' => 'house', 'room' => 'room', 'bed' => 'bed', 'vehicle' => 'trip', 'trip' => 'trip',
            'per' => str_replace('per-', '', strtolower($item->unit)), 'fee' => 'item', 'guide' => 'guide',
            default => $first ?: 'unit',
        };
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
