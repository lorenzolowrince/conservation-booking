<?php

namespace App\Support;

use App\Services\Rates\RateChangeLogger;
use Illuminate\Support\Facades\DB;

/**
 * Customised Tours (docs/customised-tours.md): the fixed lists that describe
 * how each customised-tour item is offered and counted, and the one-off setup
 * of the Danum Valley items from the 2026 "Customized Tour" sheet.
 *
 * Every item has:
 *  - a category: where it appears on the booking form (the sheet's "Category");
 *  - a charge basis: how its quantity is worked out from the group and dates;
 *  - a cost type: COMPULSORY fees and DIRECT_COST items are never discounted.
 */
class CustomisedTour
{
    public const CATEGORIES = [
        'ACCOMMODATION' => 'Accommodation',
        'ACCOMMODATION_EXTRA' => 'Accommodation extra',
        'COMPULSORY' => 'Compulsory fee',
        'MEAL' => 'F&B',
        'GUIDE' => 'Guiding',
        'TRANSPORT' => 'Transport',
        'ACTIVITY' => 'Optional activity',
        'USER_CHARGE' => 'User charges',
        'SERVICE' => 'Services',
        'FACILITY' => 'Facilities',
    ];

    public const BASES = [
        'PER_PERSON' => 'Per person, once',
        'PER_PERSON_NIGHT' => 'Per person, per night',
        'PER_PERSON_DAY' => 'Per person, per day',
        'PER_UNIT_NIGHT' => 'Per room / house, per night',
        'PER_GUIDE_DAY' => 'Per guide, per day',
        'QUANTITY' => 'Quantity chosen',
    ];

    public const COST_TYPES = [
        'STANDARD' => 'Standard (can be discounted)',
        'COMPULSORY' => 'Compulsory (no discount)',
        'DIRECT_COST' => 'Direct cost (no discount)',
    ];

    /** Meal codes used by the per-day meal plan. FULL = breakfast, lunch and dinner. */
    public const MEALS = ['B' => 'Breakfast', 'L' => 'Lunch', 'D' => 'Dinner', 'FULL' => 'Full meals (B, L, D)', 'TEA' => 'Tea break'];

    /** The guide rule from the sheet: one guide for every 6 guests or part of 6. */
    public const PAX_PER_GUIDE = 6;

    public const VISITOR_TYPES = [
        ['RESEARCHER', 'Researcher / Research Assistant / Look-See Visit'],
        ['GOVERNMENT', 'Government / Organization / NGOs'],
        ['PARTNER', 'Collaboration Partners'],
        ['NATURE_CLUB', 'Sabah Nature Club'],
    ];

    /**
     * CAT F rates from the sheet, by item name, with the CAT E rate they were
     * read next to. On a card cloned with a percentage, CAT F follows the same
     * ratio as the card's own CAT E rate.
     */
    private const CAT_F = [
        'Danum Lodge' => [1820, 1820], 'Tambun Chalet' => [475, 320], 'Tambun Chalet (Visitor Type 1)' => [220, 220],
        'Superior Deluxe' => [425, 300], 'Deluxe' => [355, 275], 'Standard' => [310, 220], 'Add-On Mattress' => [90, 90],
        'Hostel' => [105, 80], 'Tented Camp' => [90, 50], 'Conservation Fee' => [50, 50], 'Non-DSLR Camera Fee' => [20, 20],
        'Bench Fee' => [14, 14], 'Breakfast' => [60, 60], 'Lunch' => [75, 75], 'Dinner' => [90, 90],
        'Whole Day Full Meals (B, L, D)' => [225, 225], 'Tea Break' => [45, 45], 'User Charges (Hostel & Tented Camp)' => [30, 20],
    ];

    /**
     * Visitor category by age on the arrival date and Local / International:
     * [oldest age in the band, local code, international code]. Guests under
     * 6 pay the 6-12 rate.
     */
    public const AGE_BANDS = [
        [12, 'CAT_A', 'CAT_D'],
        [17, 'CAT_B', 'CAT_E'],
        [null, 'CAT_C', 'CAT_F'],
    ];

    /** Guests this age and older are adults; younger guests are children. */
    public const ADULT_AGE = 18;

    public static function categoryCodeFor(bool $international, int $age): string
    {
        foreach (self::AGE_BANDS as [$max, $local, $intl]) {
            if ($max === null || $age <= $max) {
                return $international ? $intl : $local;
            }
        }

        return $international ? 'CAT_F' : 'CAT_C';
    }

    /**
     * What a compulsory charge is for, shown to guests on the booking form
     * instead of its rate (rates are for the admin team only). Matched on the
     * item name; the first match wins. Edit the wording here.
     */
    public const CHARGE_NOTES = [
        'conservation' => 'Supports the protection and management of the conservation area.',
        'bench' => 'A charge for research visits, for each researcher, for each night.',
        'user charge' => 'A daily charge for each guest visiting the area.',
        'camera' => 'For each DSLR camera brought into the area for non-commercial use.',
    ];

    public static function chargeNote(string $name): string
    {
        foreach (self::CHARGE_NOTES as $match => $note) {
            if (str_contains(strtolower($name), $match)) {
                return $note;
            }
        }

        return 'A compulsory charge for visiting the area.';
    }

    public static function guidesFor(int $pax): int
    {
        return $pax > 0 ? (int) ceil($pax / self::PAX_PER_GUIDE) : 0;
    }

    /** Settings for an item still on the defaults, worked out from its section, name and unit. */
    public static function settingsFor(string $section, string $name, string $unit): array
    {
        $s = strtolower($section);
        $n = strtolower($name);
        $u = strtolower($unit);
        $basic = str_contains($n, 'hostel') || str_contains($n, 'tented');

        $settings = match (true) {
            str_contains($s, 'accommodation') && str_contains($n, 'mattress') => ['ACCOMMODATION_EXTRA', 'PER_UNIT_NIGHT', 'STANDARD'],
            str_contains($s, 'accommodation') && str_contains($u, 'month') => ['ACCOMMODATION', 'QUANTITY', 'STANDARD'],
            str_contains($s, 'accommodation') && (str_contains($u, 'bed') || str_contains($u, 'hammock')) => ['ACCOMMODATION', 'PER_PERSON_NIGHT', 'STANDARD'],
            str_contains($s, 'accommodation') => ['ACCOMMODATION', 'PER_UNIT_NIGHT', 'STANDARD'],
            str_contains($s, 'conservation') || str_contains($s, 'compulsory') => [
                'COMPULSORY',
                str_contains($n, 'camera') ? 'QUANTITY' : (str_contains($u, 'night') ? 'PER_PERSON_NIGHT' : 'PER_PERSON'),
                'COMPULSORY',
            ],
            str_contains($s, 'dining') || str_contains($s, 'f&b') => ['MEAL', 'PER_PERSON_DAY', 'DIRECT_COST'],
            str_contains($s, 'stewardship') || str_contains($s, 'guiding') => ['GUIDE', 'PER_GUIDE_DAY', 'DIRECT_COST'],
            str_contains($s, 'logistics') || str_contains($s, 'transport') => ['TRANSPORT', 'QUANTITY', 'DIRECT_COST'],
            str_contains($s, 'activity') => ['ACTIVITY', 'QUANTITY', 'DIRECT_COST'],
            str_contains($s, 'user charge') => ['USER_CHARGE', 'PER_PERSON_DAY', 'STANDARD'],
            str_contains($s, 'facilit') => ['FACILITY', 'QUANTITY', 'STANDARD'],
            default => ['SERVICE', 'QUANTITY', 'STANDARD'],
        };

        $meal = null;
        if ($settings[0] === 'MEAL') {
            $meal = match (true) {
                str_contains($n, 'whole day') || str_contains($n, 'full') => 'FULL',
                str_contains($n, 'breakfast') => 'B',
                str_contains($n, 'lunch') => 'L',
                str_contains($n, 'dinner') => 'D',
                str_contains($n, 'tea') => 'TEA',
                default => null,
            };
        }

        return [
            'category' => $settings[0],
            'charge_basis' => $settings[1],
            'cost_type' => $settings[2],
            'meal_code' => $meal,
            'basic_lodging' => in_array($settings[0], ['ACCOMMODATION', 'USER_CHARGE'], true) && $basic,
            // Monthly stays are arranged by staff, not booked online.
            'is_public' => ! str_contains($u, 'month'),
            // Researcher-only items: "Visitor Type 1" stays and the bench fee.
            'visitor_type_code' => str_contains($n, 'visitor type 1') || str_contains($n, 'bench fee') ? 'RESEARCHER' : null,
        ];
    }

    /**
     * Set up items that are still on the defaults (category SERVICE from the
     * migration, never touched by staff) and fill rates the sheet shows as one
     * merged cell across categories. Only adds missing rates; never changes a
     * rate that is already there. Logged in the rate change log.
     */
    /** The camera item guests choose online: DSLR cameras, non-commercial use. */
    public const DSLR_CAMERA_FEE = 'DSLR Camera Fee (Non-Commercial)';

    /**
     * The workbook's "Non-DSLR Camera Fee" becomes the DSLR camera fee
     * (16 Dec 2026). Its rates are RM 0 until the DSLR charge is set on
     * Visitor Rates > Customised, so guests say how many cameras they bring
     * and the count is on the quotation. Safe to run again.
     */
    public static function useDslrCameraFee(): void
    {
        $ids = DB::table('customised_items')->where('name', 'Non-DSLR Camera Fee')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $logger = app(RateChangeLogger::class);
        foreach (DB::table('customised_items')->whereIn('id', $ids)->get() as $item) {
            $logger->log($item->rate_card_id, 'customised_items', $item->id, 'name', $item->name, self::DSLR_CAMERA_FEE);
            foreach (DB::table('customised_item_rates')->where('customised_item_id', $item->id)->get() as $r) {
                $logger->log($item->rate_card_id, 'customised_item_rates', $r->id, 'rate', $r->rate, '0.00');
            }
        }
        DB::table('customised_items')->whereIn('id', $ids)->update(['name' => self::DSLR_CAMERA_FEE, 'unit' => 'camera']);
        DB::table('customised_item_rates')->whereIn('customised_item_id', $ids)->update(['rate' => '0.00']);
    }

    public static function backfill(): void
    {
        $logger = app(RateChangeLogger::class);
        $types = DB::table('customised_visitor_types')->pluck('id', 'code');
        $cats = DB::table('visitor_categories')->where('usage_type', 'CUSTOMISED')->pluck('id', 'code');
        $dvca = DB::table('conservation_areas')->where('code', 'DVCA')->value('id');
        [$a, $b, $c, $d, $e, $f] = [$cats['CAT_A'] ?? null, $cats['CAT_B'] ?? null, $cats['CAT_C'] ?? null, $cats['CAT_D'] ?? null, $cats['CAT_E'] ?? null, $cats['CAT_F'] ?? null];

        foreach (DB::table('customised_items')->where('settings_reviewed', false)->orderBy('id')->get() as $item) {
            $s = self::settingsFor($item->section, $item->name, $item->unit);
            DB::table('customised_items')->where('id', $item->id)->update([
                'category' => $s['category'],
                'charge_basis' => $s['charge_basis'],
                'cost_type' => $s['cost_type'],
                'meal_code' => $s['meal_code'],
                'basic_lodging' => $s['basic_lodging'],
                'is_public' => $s['is_public'],
                'customised_visitor_type_id' => $s['visitor_type_code'] ? ($types[$s['visitor_type_code']] ?? null) : null,
                'settings_reviewed' => true,
            ]);

            if (! $a) {
                continue;
            }
            $rates = DB::table('customised_item_rates')->where('customised_item_id', $item->id)->pluck('rate', 'visitor_category_id');
            $add = [];
            $has = fn ($id) => $id && $rates->has($id);

            // CAT F from the sheet (it was empty in the first import).
            if ($f && ! $has($f) && isset(self::CAT_F[$item->name]) && $has($e) && (int) $item->conservation_area_id === (int) $dvca) {
                [$sheetF, $sheetE] = self::CAT_F[$item->name];
                $add[$f] = Money::format(Money::divideHalfUp(Money::cents($rates[$e]) * $sheetF, $sheetE));
            }
            // Merged cells: one rate for A-C (and one for D-F), or one for all six.
            if ($has($a) && ! $has($b) && ! $has($c)) {
                $add[$b] = $rates[$a];
                $add[$c] = $rates[$a];
                if (! $has($d) && ! $has($e) && ! $has($f)) {
                    $add[$d] = $add[$e] = $add[$f] = $rates[$a];
                }
            }
            if ($has($d) && ! $has($e) && ! $has($f)) {
                $add[$e] = $rates[$d];
                $add[$f] = $rates[$d];
            }

            foreach ($add as $categoryId => $rate) {
                if ($categoryId && ! $rates->has($categoryId)) {
                    $id = DB::table('customised_item_rates')->insertGetId(['customised_item_id' => $item->id, 'visitor_category_id' => $categoryId, 'rate' => $rate]);
                    $logger->log($item->rate_card_id, 'customised_item_rates', $id, '(created)', null, "{$item->name}: {$rate} (from the Customized Tour sheet)");
                }
            }
        }
    }
}
