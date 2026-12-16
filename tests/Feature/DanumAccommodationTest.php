<?php

namespace Tests\Feature;

use App\Models\ConservationArea;
use Database\Seeders\ConservationAreaSeeder;
use Database\Seeders\VisitorRates2026Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Danum Valley's places to stay from the team's list (migration 2026_12_17_100001). */
class DanumAccommodationTest extends TestCase
{
    use RefreshDatabase;

    public function test_danum_places_rooms_and_package_links_are_set_up(): void
    {
        $this->seed(ConservationAreaSeeder::class);
        $this->seed(VisitorRates2026Seeder::class);
        $migration = require database_path('migrations/2026_12_17_100001_set_up_danum_accommodation.php');
        $migration->up();
        $migration->up(); // safe to run again

        $danum = ConservationArea::where('code', 'DVCA')->sole();
        $types = DB::table('accommodation_types')->where('conservation_area_id', $danum->id)->where('is_active', true)
            ->pluck('total_units', 'name')->all();
        $this->assertEquals(['Hostel' => 80, 'Superior Deluxe' => 2, 'Deluxe Resthouse' => 7, 'Standard Resthouse' => 11, 'Manggaris Tented Camp' => 20], $types);

        $named = fn (string $name) => DB::table('accommodation_units as u')->join('accommodation_types as t', 't.id', '=', 'u.accommodation_type_id')
            ->where('t.conservation_area_id', $danum->id)->where('t.name', $name)->pluck('u.name')->all();
        $this->assertSame(['Room 1 (King bed)', 'Room 2 (Twin sharing)'], $named('Superior Deluxe'));
        $this->assertCount(80, $named('Hostel'));
        $this->assertContains('Male bed 40', $named('Hostel'));

        $links = DB::table('rate_room_types as r')->join('accommodation_types as t', 't.id', '=', 'r.accommodation_type_id')
            ->where('r.conservation_area_id', $danum->id)->pluck('t.name', 'r.code')->all();
        $this->assertEquals(['SUPDLX' => 'Superior Deluxe', 'DLX' => 'Deluxe Resthouse', 'STD' => 'Standard Resthouse',
            'HOSTEL' => 'Hostel', 'TENT' => 'Manggaris Tented Camp'], $links);

        $this->get(route('areas.show', $danum->slug))->assertOk()
            ->assertSee('Manggaris Tented Camp')->assertSee('80 beds')->assertSee('7 rooms')
            ->assertDontSee('Canopy Suite')->assertSee('booked as part of a package');
    }
}
