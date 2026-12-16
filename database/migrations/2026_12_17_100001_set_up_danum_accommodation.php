<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Danum Valley's real places to stay, from the team's list (17 Dec 2026):
 * room counts, guests per room, facilities and named rooms, linked to the
 * package room types so package bookings take rooms. The hostel is one type
 * of 80 beds (Female and Male buildings, 40 each). The original setup's
 * Borneo Rainforest Lodge Chalet and Canopy Suite are switched off. Tambun
 * Chalet waits for the team to confirm its rooms.
 *
 * Prices per night are the customised-tour rates for Cat C (Malaysian adult)
 * and Cat F (foreign adult); stays are booked as packages or customised tours.
 */
return new class extends Migration
{
    private const PLACES = [
        'SUPDLX' => [
            'name' => 'Superior Deluxe', 'type' => 'guesthouse', 'capacity' => 2, 'prices' => [200, 425],
            'description' => 'Room 1 has a king bed and Room 2 is twin sharing. One add-on mattress can be added to a room.',
            'amenities' => ['Attached bathroom', 'Air-conditioned', 'Attached veranda', 'Water heater shower', 'Mini fridge', 'Coffee & tea'],
            'units' => ['Room 1 (King bed)', 'Room 2 (Twin sharing)'],
        ],
        'DLX' => [
            'name' => 'Deluxe Resthouse', 'type' => 'guesthouse', 'capacity' => 2, 'prices' => [180, 355],
            'description' => 'Twin-sharing rooms. No add-on mattress.',
            'amenities' => ['Attached bathroom', 'Air-conditioned', 'Water heater shower', 'Coffee & tea'],
            'units' => ['Deluxe', 7],
        ],
        'STD' => [
            'name' => 'Standard Resthouse', 'type' => 'guesthouse', 'capacity' => 2, 'prices' => [160, 310],
            'description' => 'Twin-sharing rooms. One add-on mattress can be added to a room.',
            'amenities' => ['Attached bathroom', 'Ceiling fan', 'Attached veranda', 'Water heater shower', 'Coffee & tea'],
            'units' => ['Standard', 11],
        ],
        'HOSTEL' => [
            'name' => 'Hostel', 'type' => 'hostel', 'capacity' => 1, 'prices' => [55, 105],
            'description' => 'Dormitory style, in two separate buildings for female and male guests (40 beds each), each with a common bathroom. A kitchen with gas, stove and cooking utensils is available for rent. No add-on mattress.',
            'amenities' => ['Bunk beds', 'Shared bathroom', 'Kitchen for rent'],
            'units' => [['Female bed', 40], ['Male bed', 40]],
        ],
        'TENT' => [
            'name' => 'Manggaris Tented Camp', 'type' => 'camp', 'capacity' => 1, 'prices' => [35, 90],
            'description' => 'Tented camp and camping ground with hammocks. No add-on mattress.',
            'amenities' => ['Hammocks', 'Shared kitchen & utensils'],
            'units' => ['Hammock', 20],
        ],
    ];

    public function up(): void
    {
        $area = DB::table('conservation_areas')->where('code', 'DVCA')->value('id');
        if (! $area) {
            return;
        }
        $now = now();

        DB::table('accommodation_types')->where('conservation_area_id', $area)
            ->whereIn('name', ['Borneo Rainforest Lodge Chalet', 'Canopy Suite'])->update(['is_active' => false, 'updated_at' => $now]);

        foreach (self::PLACES as $code => $p) {
            $names = $this->unitNames($p['units']);
            $row = [
                'conservation_area_id' => $area, 'name' => $p['name'], 'type' => $p['type'], 'description' => $p['description'],
                'capacity' => $p['capacity'], 'total_units' => count($names),
                'price_per_night' => $p['prices'][0], 'price_per_night_foreigner' => $p['prices'][1],
                'amenities' => json_encode($p['amenities']), 'is_active' => true, 'updated_at' => $now,
            ];
            // The original setup's hostel becomes the real one.
            $id = DB::table('accommodation_types')->where('conservation_area_id', $area)
                ->whereIn('name', $code === 'HOSTEL' ? ['Hostel', 'Field Centre Hostel'] : [$p['name']])->value('id');
            if ($id) {
                DB::table('accommodation_types')->where('id', $id)->update($row);
            } else {
                $id = DB::table('accommodation_types')->insertGetId($row + ['created_at' => $now]);
            }

            $have = DB::table('accommodation_units')->where('accommodation_type_id', $id)->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
            foreach ($names as $i => $name) {
                if (! in_array(mb_strtolower($name), $have, true)) {
                    DB::table('accommodation_units')->insert([
                        'accommodation_type_id' => $id, 'conservation_area_id' => $area, 'name' => $name,
                        'is_active' => true, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            DB::table('rate_room_types')->where('conservation_area_id', $area)->where('code', $code)
                ->update(['accommodation_type_id' => $id]);
        }
    }

    /** ['Room A', 'Room B'] as given, ['Deluxe', 7] as Deluxe 1..7, or a list of such pairs. */
    private function unitNames(array $units): array
    {
        if (is_string($units[0]) && is_int($units[1] ?? null)) {
            return array_map(fn ($n) => "{$units[0]} {$n}", range(1, $units[1]));
        }
        if (is_array($units[0])) {
            return array_merge(...array_map(fn ($u) => $this->unitNames($u), $units));
        }

        return $units;
    }

    public function down(): void
    {
        $area = DB::table('conservation_areas')->where('code', 'DVCA')->value('id');
        if (! $area) {
            return;
        }
        DB::table('rate_room_types')->where('conservation_area_id', $area)->whereIn('code', array_keys(self::PLACES))->update(['accommodation_type_id' => null]);
        DB::table('accommodation_types')->where('conservation_area_id', $area)
            ->whereIn('name', ['Borneo Rainforest Lodge Chalet', 'Canopy Suite'])->update(['is_active' => true]);
    }
};
