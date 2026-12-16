<?php

namespace App\Services\Rates;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\CustomisedItem;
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
 * date, for the group's guests (TourGuests: each guest's visitor category
 * CAT A-F and visitor type). Per-guest items (fees, meals, beds, user
 * charges) are priced for each category; shared items (rooms, guides,
 * transport, activities, facilities) at the highest rate among the group's
 * categories. Items for one visitor type (e.g. the bench fee) are charged
 * for those guests only. Totals follow the quotation sheet
 * (QuotationCalculator): admin charge, SST, and tourism tax for the
 * international guests. The booking keeps the result as price lines and a
 * quotation, so staff can adjust it later.
 *
 * The tour, as sent by the form (all ids are customised_items ids):
 *   guests (see TourGuests), group_name,
 *   guests[i][stay] = each guest's accommodation item ('' = none; a guest
 *   without it takes accommodation_item_id, the whole group's), units[id] =
 *   rooms or houses of each room-type stay (a single number when there is
 *   one), rooms = rooms of the international guests (tourism tax),
 *   extras[id] = units a night,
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
     *               nights: int, days: int, pax: int, guides: int, guests: Collection, summary: array, types: Collection}
     */
    public function price(array $data, RateCard $card, int $areaId): array
    {
        $tour = is_array($data['tour'] ?? null) ? $data['tour'] : [];
        $checkIn = Carbon::parse($data['check_in_date'])->startOfDay();
        $nights = max(0, (int) $checkIn->diffInDays(Carbon::parse($data['check_out_date'])->startOfDay()));
        $days = $nights + 1;

        // The group, guest by guest: category from age and Local / International.
        $guests = TourGuests::read($tour, $checkIn);
        $pax = $guests->count();
        $guides = CustomisedTour::guidesFor($pax);
        $types = $guests->pluck('type')->unique('id')->values();
        $categories = $guests->pluck('category')->unique('id')->sortBy('sort_order')->values();

        $items = CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('conservation_area_id', $areaId)
            ->where('is_active', true)->where('is_public', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (CustomisedItem $i) => $i->customised_visitor_type_id === null || $types->contains('id', $i->customised_visitor_type_id))
            ->keyBy('id');

        // The guests an item is for: everyone, or only those of its visitor type (e.g. the bench fee, researchers only).
        $guestsFor = fn (CustomisedItem $i) => $i->customised_visitor_type_id === null
            ? $guests : $guests->filter(fn ($g) => $g['type']->id === (int) $i->customised_visitor_type_id);
        $rateFor = fn (CustomisedItem $i, VisitorCategory $c) => $i->rates->firstWhere('visitor_category_id', $c->id)?->rate;
        // Shared items (rooms, guides, transport, activities...): the highest rate among the group's categories.
        // $who: only these guests (e.g. those staying in a room type).
        $shared = function (CustomisedItem $i, ?Collection $who = null) use ($guestsFor, $rateFor) {
            $best = null;
            foreach (($who ?? $guestsFor($i))->pluck('category')->unique('id') as $c) {
                $r = $rateFor($i, $c);
                if ($r !== null && ($best === null || Money::cents($r) > Money::cents($best[1]))) {
                    $best = [$c, $r];
                }
            }

            return $best;
        };
        $offered = $items->filter(fn ($i) => $shared($i) !== null);

        // An item the guest asked for must be offered to someone in the group.
        $pick = function ($id, string $field, array $kinds) use ($items, $offered) {
            $item = $items->get((int) $id);
            if (! $item || ! in_array($item->category, $kinds, true)) {
                $this->fail($field, 'That choice is not available here. Please choose again.');
            }
            if (! $offered->has($item->id)) {
                $this->fail($field, "{$item->name} is not offered to your group.");
            }

            return $item;
        };

        $plural = fn (int $n, string $word) => $n.' '.($n === 1 ? $word : $word.'s');
        $short = fn (VisitorCategory $c) => ucwords(strtolower(str_replace('_', ' ', $c->code)));
        $lines = [];
        $addShared = function (CustomisedItem $item, int $qty, string $detail = '', ?Collection $who = null) use (&$lines, $shared) {
            if ($qty > 0) {
                [$category, $rate] = $shared($item, $who);
                $lines[] = ['item' => $item, 'qty' => $qty, 'rate' => $rate, 'category' => $category, 'detail' => $detail];
            }
        };
        // Per-guest items: one line for each visitor category, at that category's rate.
        // $required: the guest chose it, so every category must have a rate.
        $addPerGuest = function (CustomisedItem $item, int $times, string $per, string $field, bool $required, ?Collection $who = null) use (&$lines, $guestsFor, $rateFor, $plural, $short) {
            $pool = $guestsFor($item);
            if ($who !== null) {
                $pool = $pool->filter(fn ($g) => $who->contains('index', $g['index']));
            }
            foreach ($pool->groupBy(fn ($g) => $g['category']->id) as $group) {
                $category = $group->first()['category'];
                $rate = $rateFor($item, $category);
                if ($rate === null) {
                    if ($required) {
                        $this->fail($field, "{$item->name} is not offered to {$category->name}.");
                    }

                    continue;
                }
                $n = $group->count();
                if ($n * $times > 0) {
                    $lines[] = ['item' => $item, 'qty' => $n * $times, 'rate' => $rate, 'category' => $category,
                        'detail' => $short($category).': '.$plural($n, 'guest').($per !== '' ? " × {$per}" : '')];
                }
            }
        };

        $summary = TourGuests::summary($guests);
        $config = [
            'group_name' => mb_substr(trim((string) ($tour['group_name'] ?? '')), 0, 120) ?: null,
            'visitor_type' => $types->pluck('name')->join(', '),
            'visitor_category' => $categories->pluck('name')->join(', '),
            'guests_summary' => $summary,
            'nights' => $nights, 'days' => $days, 'guides' => $guides,
        ];

        // Accommodation, guest by guest: each guest stays in one type (a resthouse
        // room, a hostel bed...) or none. Room types are charged by the rooms or
        // houses booked, at the highest rate among the guests staying there;
        // beds are charged per guest, per night, at each guest's rate.
        $groupStay = (string) ($tour['accommodation_item_id'] ?? '');
        $byItem = [];
        foreach ($guests as $g) {
            $id = $g['stay'] ?? $groupStay;
            if ($id === '' || $id === '0') {
                continue;
            }
            $field = $g['stay'] === null ? 'tour.accommodation_item_id' : "tour.guests.{$g['index']}.stay";
            $item = $pick($id, $field, ['ACCOMMODATION']);
            if ($rateFor($item, $g['category']) === null || ($item->customised_visitor_type_id !== null && $item->customised_visitor_type_id !== $g['type']->id)) {
                $this->fail($field, "{$item->name} is not offered to {$g['name']} ({$g['category']->name}).");
            }
            $byItem[$item->id] ??= ['item' => $item, 'guests' => collect()];
            $byItem[$item->id]['guests']->push($g);
        }
        if ($byItem !== [] && $nights < 1) {
            $this->fail($groupStay !== '' ? 'tour.accommodation_item_id' : 'tour.guests', 'Accommodation needs at least one night. Choose a check-out date after the arrival date, or no accommodation.');
        }
        $units = $tour['units'] ?? null;
        $stays = [];
        $stayOf = [];
        foreach ($byItem as $id => ['item' => $lodging, 'guests' => $staying]) {
            $n = $staying->count();
            foreach ($staying as $g) {
                $stayOf[$g['index']] = $lodging;
            }
            if (in_array($lodging->charge_basis, ['PER_UNIT_NIGHT', 'QUANTITY'], true)) {
                $count = is_array($units) ? (int) ($units[$id] ?? 0) : (count($byItem) === 1 ? (int) $units : 0);
                if ($count < 1 || $count > 200) {
                    $this->fail(is_array($units) || count($byItem) > 1 ? "tour.units.$id" : 'tour.units', "Enter how many {$this->unitWord($lodging)}s you need for {$lodging->name} (1 to 200).");
                }
                $addShared($lodging, $lodging->charge_basis === 'PER_UNIT_NIGHT' ? $count * $nights : $count, $plural($count, $this->unitWord($lodging)).' × '.$plural($nights, 'night'), $staying);
                $stays[] = ['name' => $lodging->name, 'guests' => $n, 'units' => $count, 'unit' => $this->unitWord($lodging)];
            } else {
                $addPerGuest($lodging, $nights, $plural($nights, 'night'), 'tour.guests', true, $staying);
                $stays[] = ['name' => $lodging->name, 'guests' => $n];
            }
        }
        if ($stays !== []) {
            $config['stays'] = $stays;
            $config['accommodation'] = collect($stays)->map(fn ($s) => $s['name'].' ('.$plural($s['guests'], 'guest')
                .(isset($s['units']) ? ', '.$plural($s['units'], $s['unit']) : '').')')->join('; ');
            if (count($byItem) === 1) {
                $config['accommodation_item_id'] = array_key_first($byItem);
            }

            foreach ((array) ($tour['extras'] ?? []) as $id => $qty) {
                if ((int) $qty < 1) {
                    continue;
                }
                $extra = $pick($id, "tour.extras.$id", ['ACCOMMODATION_EXTRA']);
                if ((int) $qty > 200) {
                    $this->fail("tour.extras.$id", "{$extra->name}: 200 at most.");
                }
                $addShared($extra, (int) $qty * $nights, $plural((int) $qty, 'unit').' × '.$plural($nights, 'night'));
                $config['extras'][$extra->name] = (int) $qty;
            }
        }
        $guests = $guests->map(fn ($g) => $g + ['stay_name' => ($stayOf[$g['index']] ?? null)?->name]);

        // Own food: only when everyone staying is in the hostel or tented camp.
        $basic = $stayOf !== [] && collect($stayOf)->every(fn ($i) => (bool) $i->basic_lodging);
        $times = fn (CustomisedItem $i) => match ($i->charge_basis) {
            'PER_PERSON_NIGHT' => [$nights, $plural($nights, 'night')],
            'PER_PERSON_DAY' => [$days, $plural($days, 'day')],
            default => [1, ''],
        };

        // Compulsory fees, charged automatically (the camera fee is chosen below).
        foreach ($offered->where('category', 'COMPULSORY')->where('charge_basis', '!=', 'QUANTITY') as $item) {
            if (in_array($item->charge_basis, ['PER_PERSON', 'PER_PERSON_NIGHT', 'PER_PERSON_DAY'], true)) {
                [$n, $per] = $times($item);
                $addPerGuest($item, $n, $per, 'tour', false);
            } elseif ($item->charge_basis === 'PER_GUIDE_DAY') {
                $addShared($item, $guides * $days, $plural($guides, 'guide').' × '.$plural($days, 'day'));
            }
        }

        // User charges: the hostel & tented camp rate for guests staying there,
        // the other rate for everyone else.
        $charges = $offered->where('category', 'USER_CHARGE');
        foreach ($guests->groupBy(fn ($g) => (bool) ($stayOf[$g['index']] ?? null)?->basic_lodging ? 'basic' : 'other') as $kind => $who) {
            $userCharge = $charges->first(fn ($i) => $i->basic_lodging === ($kind === 'basic')) ?? $charges->first();
            if ($userCharge) {
                [$n, $per] = $times($userCharge);
                $addPerGuest($userCharge, $n, $per, 'tour', false, $who);
            }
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
                    $this->fail("tour.meals.$day", CustomisedTour::MEALS[$code].' is not offered to your group.');
                }
                $mealDays[$code] = ($mealDays[$code] ?? 0) + 1;
            }
            $plan[$day] = $codes;
        }
        foreach (['FULL', 'B', 'L', 'D', 'TEA'] as $code) {
            if (! empty($mealDays[$code])) {
                $addPerGuest($meals[$code], $mealDays[$code], $plural($mealDays[$code], 'day'), 'tour.meals', true);
            }
        }
        ksort($plan);
        $config['meals'] = $plan;

        // Guides: one for every six guests, for each day.
        $guideItems = $offered->where('category', 'GUIDE');
        if ($guideItems->isNotEmpty()) {
            $guide = $pick($tour['guide_item_id'] ?? 0, 'tour.guide_item_id', ['GUIDE']);
            $addShared($guide, $guides * $days, $plural($guides, 'guide').' × '.$plural($days, 'day'));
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
            // Optional activities depend on the weather and are paid at the
            // destination: recorded for planning, never charged on the quotation.
            if ($item->category === 'ACTIVITY') {
                $config['activities'][$item->name] = $qty;

                continue;
            }
            $addShared($item, $qty, $plural($qty, $this->unitWord($item)));
            $config['items'][$item->name] = $qty;
        }

        if ($lines === []) {
            $this->fail('tour', 'Choose at least one item for your tour.');
        }

        // Tourism tax: international guests staying overnight, per room per
        // night. Rooms default to two guests to a room.
        $intl = $guests->filter(fn ($g) => $g['international'] && isset($stayOf[$g['index']]))->count();
        $rooms = 0;
        if ($intl > 0) {
            $rooms = ($tour['rooms'] ?? '') === '' || $tour['rooms'] === null ? (int) ceil($intl / 2) : (int) $tour['rooms'];
            if ($rooms < 1 || $rooms > $intl) {
                $this->fail('tour.rooms', 'Enter how many rooms your international guests need: 1 to '.$intl.'.');
            }
            $config['rooms'] = $rooms;
        }
        $totals = $this->calculator->calculate(
            array_map(fn ($l) => ['qty' => $l['qty'], 'rate' => $l['rate']], $lines),
            0, $card->admin_charge_pct, $card->sst_pct, $card->ttx_per_night_intl, $nights, $rooms, $rooms > 0, 0,
        );

        // The quotation's main category: the group's highest (foreign adults before local, adults before children).
        $category = $categories->last();

        return compact('lines', 'totals', 'config', 'category', 'card', 'nights', 'days', 'pax', 'guides', 'guests', 'summary', 'types');
    }

    /** The priced tour in the shape BookingPricer returns. */
    public function bookingResult(array $priced): array
    {
        $market = $priced['summary']['international'] > 0 ? 'INTL' : 'LOCAL';
        $lines = [];
        foreach ($priced['lines'] as $i => $l) {
            $unit = Money::cents($l['rate']);
            $lines[] = [
                'kind' => 'CUSTOMISED', 'description' => $l['item']->name.($l['detail'] ? " ({$l['detail']})" : ''),
                'market' => $l['category']->market === 'INTL' ? 'INTL' : 'LOCAL', 'visitor_category_id' => $l['category']->id,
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
                'This is an estimate for your group, including the '.(float) $card->admin_charge_pct.'% admin charge. Our team checks every request and confirms the final quotation with you.',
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
            'visitor_type' => mb_substr($priced['config']['visitor_type'], 0, 120),
            'visitor_category_id' => $priced['category']->id,
            'adults' => $priced['summary']['adults'],
            'children' => $priced['summary']['children'],
            'intl_pax' => $priced['summary']['international'],
            'ttx_rooms' => $priced['config']['rooms'] ?? null,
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
                'visitor_category_id' => $l['category']->id,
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

        $quotation->loadMissing('lines.visitorCategory', 'visitorCategory');
        $market = $quotation->visitorCategory?->market === 'INTL' || $quotation->intl_pax > 0 ? 'INTL' : 'LOCAL';
        $lines = [];
        foreach ($quotation->lines as $l) {
            $whole = Money::cents($l->qty) % 100 === 0;
            $category = $l->visitorCategory ?? $quotation->visitorCategory;
            $label = $l->visitor_category_id && $l->visitor_category_id !== $quotation->visitor_category_id
                ? ' ('.ucwords(strtolower(str_replace('_', ' ', $category->code))).')' : '';
            $lines[] = ['CUSTOMISED', $l->description.$label.($whole ? '' : " ({$l->qty} × {$l->rate})"), $whole ? (int) $l->qty : 1, $whole ? $l->rate : $l->amount, $l->amount, '0.00',
                $category?->id, $category?->market === 'INTL' ? 'INTL' : 'LOCAL'];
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
            foreach ($lines as $i => $line) {
                [$kind, $description, $qty, $unit, $amount, $included] = $line;
                $booking->priceLines()->create([
                    'rate_card_id' => $quotation->rate_card_id, 'kind' => $kind, 'description' => mb_substr($description, 0, 255),
                    'market' => $line[7] ?? $market, 'visitor_category_id' => $line[6] ?? $quotation->visitor_category_id,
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

    /** Items for the booking form, per area, for one card, without their rates. */
    public static function formOptions(RateCard $card): Collection
    {
        return CustomisedItem::with('rates')->where('rate_card_id', $card->id)->where('is_active', true)->where('is_public', true)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->groupBy('conservation_area_id')
            ->map(fn ($items) => $items->map(fn (CustomisedItem $i) => [
                'id' => $i->id, 'name' => $i->name, 'section' => $i->section, 'category' => $i->category,
                'basis' => $i->charge_basis, 'meal' => $i->meal_code, 'basic' => $i->basic_lodging,
                'type' => $i->customised_visitor_type_id, 'unit' => $i->unit,
                // The categories it is offered to; never the rates (for the admin team only).
                'cats' => $i->rates->pluck('visitor_category_id')->values(),
                // What a compulsory charge is for, shown instead of its rate.
                'note' => in_array($i->category, ['COMPULSORY', 'USER_CHARGE'], true) ? CustomisedTour::chargeNote($i->name) : null,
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
