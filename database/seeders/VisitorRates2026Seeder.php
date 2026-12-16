<?php

namespace Database\Seeders;

use App\Models\ConservationArea;
use App\Models\RateCard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the 2026 visitor rates (Excel "ITEMISED RATE FOR VISITORS TYPE 2026").
 *
 * The data file keeps the workbook's own IDs. They are mapped to this
 * database's rows by code: conservation areas must already exist (matched on
 * code, never renamed), shared master data (booking types, visitor
 * categories, stay durations, rate items, room types) is created if missing,
 * and everything rate-card specific is inserted under a new rate card.
 *
 *   php artisan db:seed --class=VisitorRates2026Seeder
 */
class VisitorRates2026Seeder extends Seeder
{
    private array $data;

    /** Workbook id => local id, per table. */
    private array $map = [];

    public function run(): void
    {
        $this->data = require __DIR__.'/data/visitor_rates_2026.php';
        $cardRow = $this->rows('rate_cards')[0];

        if (RateCard::where('name', $cardRow['name'])->exists()) {
            $this->command?->warn("Rate card \"{$cardRow['name']}\" already exists; nothing seeded.");

            return;
        }

        DB::transaction(function () {
            $this->mapAreas();
            $this->master('booking_types', ['name']);
            $this->master('visitor_categories', ['name', 'age_min', 'age_max', 'usage_type', 'market', 'sort_order']);
            $this->master('stay_durations', ['days', 'nights']);
            $this->master('rate_items', ['name', 'item_group', 'unit', 'price_bucket']);
            $this->roomTypes();
            $this->areaBookingTypes();
            $this->rateCard();
            $this->rateTables();
        });

        $this->command?->info('Visitor rates 2026 seeded.');
    }

    private function mapAreas(): void
    {
        foreach ($this->rows('conservation_areas') as $row) {
            $id = ConservationArea::where('code', $row['code'])->value('id');
            if (! $id) {
                throw new RuntimeException("Conservation area {$row['code']} ({$row['name']}) is missing. Add it under Admin → Conservation Areas first.");
            }
            $this->map['area'][$row['id']] = $id;
        }
    }

    /** Shared lookup tables: reuse a row with the same code, otherwise create it. */
    private function master(string $table, array $fields): void
    {
        foreach ($this->rows($table) as $row) {
            $id = DB::table($table)->where('code', $row['code'])->value('id');
            $id ??= DB::table($table)->insertGetId(['code' => $row['code']] + array_intersect_key($row, array_flip($fields)));
            $this->map[$table][$row['id']] = $id;
        }
    }

    private function roomTypes(): void
    {
        foreach ($this->rows('accommodation_types') as $row) {
            $area = $this->map['area'][$row['area_id']];
            $id = DB::table('rate_room_types')->where('conservation_area_id', $area)->where('code', $row['code'])->value('id');
            $id ??= DB::table('rate_room_types')->insertGetId([
                'conservation_area_id' => $area,
                'code' => $row['code'],
                'name' => $row['name'],
                'allow_single' => $row['allow_single'],
                'allow_twin' => $row['allow_twin'],
                'sort_order' => $row['sort_order'],
            ]);
            $this->map['room'][$row['id']] = $id;
        }
    }

    private function areaBookingTypes(): void
    {
        foreach ($this->rows('area_booking_types') as $row) {
            DB::table('area_booking_types')->insertOrIgnore([
                'conservation_area_id' => $this->map['area'][$row['area_id']],
                'booking_type_id' => $this->map['booking_types'][$row['booking_type_id']],
                'is_active' => $row['is_active'],
            ]);
        }
    }

    private function rateCard(): void
    {
        $row = $this->rows('rate_cards')[0];
        $card = RateCard::create(array_diff_key($row, ['id' => 1]) + [
            'transfer_schedule_note' => "Mon–Fri: LDU → DVSC 9:30am & 3:00pm, DVSC → LDU 9:30am.\nSat & Sun: check-out only.",
        ]);
        $this->map['card'][$row['id']] = $card->id;
    }

    private function rateTables(): void
    {
        $card = fn ($r) => $this->map['card'][$r['rate_card_id']];
        $area = fn ($r) => $this->map['area'][$r['area_id']];
        $room = fn ($id) => $id === null ? null : $this->map['room'][$id];
        $dur = fn ($id) => $id === null ? null : $this->map['stay_durations'][$id];
        $cat = fn ($id) => $id === null ? null : $this->map['visitor_categories'][$id];
        $item = fn ($id) => $this->map['rate_items'][$id];

        $this->insert('day_visit_rates', fn ($r) => [
            'rate_card_id' => $card($r), 'conservation_area_id' => $area($r),
            'visitor_category_id' => $cat($r['visitor_category_id']), 'item_name' => $r['item_name'],
            'malaysian_rate' => $r['malaysian_rate'], 'non_malaysian_rate' => $r['non_malaysian_rate'], 'unit' => $r['unit'],
        ]);

        $this->insert('package_item_rates', fn ($r) => [
            'rate_card_id' => $card($r), 'conservation_area_id' => $area($r), 'market' => $r['market'],
            'rate_item_id' => $item($r['rate_item_id']), 'rate_room_type_id' => $room($r['accommodation_type_id']),
            'stay_duration_id' => $dur($r['stay_duration_id']), 'adult_rate' => $r['adult_rate'], 'child_rate' => $r['child_rate'],
        ]);

        $this->insert('package_components', fn ($r) => [
            'rate_card_id' => $card($r), 'conservation_area_id' => $area($r), 'rate_item_id' => $item($r['rate_item_id']),
            'qty_basis' => $r['qty_basis'], 'qty_fixed' => $r['qty_fixed'], 'sort_order' => $r['sort_order'],
        ]);

        $this->insert('child_room_rules', fn ($r) => [
            'rate_card_id' => $card($r), 'conservation_area_id' => $area($r), 'market' => $r['market'],
            'rate_room_type_id' => $room($r['accommodation_type_id']), 'basis' => $r['basis'],
        ]);

        $this->insert('add_on_items', fn ($r) => [
            'rate_card_id' => $card($r), 'conservation_area_id' => $area($r), 'code' => $r['code'], 'name' => $r['name'],
            'malaysian_rate' => $r['malaysian_rate'], 'non_malaysian_rate' => $r['non_malaysian_rate'], 'unit' => $r['unit'],
            'min_pax' => $r['min_pax'], 'max_pax' => $r['max_pax'], 'min_days' => $r['min_days'],
        ]);

        foreach ($this->rows('customised_items') as $r) {
            $this->map['customised'][$r['id']] = DB::table('customised_items')->insertGetId([
                'rate_card_id' => $card($r), 'conservation_area_id' => $area($r), 'section' => $r['section'],
                'name' => $r['name'], 'unit' => $r['unit'], 'sort_order' => $r['sort_order'],
            ]);
        }

        $this->insert('customised_item_rates', fn ($r) => [
            'customised_item_id' => $this->map['customised'][$r['customised_item_id']],
            'visitor_category_id' => $cat($r['visitor_category_id']), 'rate' => $r['rate'],
        ]);
        // Item settings, CAT F and merged-cell rates from the Customized Tour sheet.
        \App\Support\CustomisedTour::backfill();
        \App\Support\CustomisedTour::useDslrCameraFee();

        $now = now();
        $this->insert('package_prices', fn ($r) => [
            'rate_card_id' => $card($r), 'conservation_area_id' => $area($r), 'market' => $r['market'],
            'rate_room_type_id' => $room($r['accommodation_type_id']), 'stay_duration_id' => $dur($r['stay_duration_id']),
            'occupancy' => $r['occupancy'], 'generated_at' => $now,
        ] + array_intersect_key($r, array_flip([
            'compulsory_fee', 'experience_amount', 'room_amount', 'subtotal', 'subtotal_rounded',
            'sst_amount', 'ttx_amount', 'final_total',
        ])));

        // The workbook charged tourism tax per guest; it is per room (16 Dec 2026),
        // so the prices are worked out again with the generator.
        foreach (DB::table('package_prices')->distinct()->get(['rate_card_id', 'conservation_area_id']) as $p) {
            app(\App\Services\PackagePriceGenerator::class)->generate((int) $p->rate_card_id, (int) $p->conservation_area_id);
        }
    }

    private function insert(string $table, callable $toRow): void
    {
        $rows = array_map($toRow, $this->rows($table));
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /** Rows of one workbook table as column => value arrays. */
    private function rows(string $table): array
    {
        $t = $this->data[$table];

        return array_map(fn ($row) => array_combine($t['columns'], $row), $t['rows']);
    }
}
