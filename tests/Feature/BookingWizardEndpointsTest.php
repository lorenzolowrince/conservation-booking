<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingWizardEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_page_renders_wizard_with_options_for_every_area(): void
    {
        $area = ConservationArea::factory()->create(['short_name' => 'Danum Test']);
        $package = Package::factory()->create(['conservation_area_id' => $area->id, 'name' => 'Canopy Walk Trail']);
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'name' => 'River Lodge']);
        Package::factory()->create(['conservation_area_id' => $area->id, 'name' => 'Hidden Package', 'is_active' => false]);

        $this->get(route('booking.create'))
            ->assertOk()
            ->assertSee('Danum Test')
            ->assertSee('Canopy Walk Trail')
            ->assertSee('River Lodge')
            ->assertDontSee('Hidden Package')
            ->assertSee('name="package_id" value="' . $package->id . '"', false)
            ->assertSee('name="accommodation_type_id" value="' . $acc->id . '"', false);
    }

    public function test_calendar_marks_full_blocked_limited_and_available_days(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => 8]);

        $month = now()->addMonthNoOverflow()->startOfMonth();
        $d = fn(int $day) => $month->copy()->addDays($day - 1)->toDateString();

        // Day 5: fully booked (8/8). Day 6: limited (6/8 → 2 left ≤ 25%). Day 9: blocked.
        Booking::factory()->confirmed()->create([
            'conservation_area_id' => $area->id, 'package_id' => $package->id,
            'check_in_date' => $d(5), 'check_out_date' => $d(6), 'num_adults' => 8, 'num_children' => 0,
        ]);
        Booking::factory()->confirmed()->create([
            'conservation_area_id' => $area->id, 'package_id' => $package->id,
            'check_in_date' => $d(6), 'check_out_date' => $d(7), 'num_adults' => 6, 'num_children' => 0,
        ]);
        AvailabilityBlock::create(['package_id' => $package->id, 'start_date' => $d(9), 'end_date' => $d(9), 'reason' => 'Maintenance', 'created_by' => User::factory()->create()->id]);

        $response = $this->getJson(route('booking.calendar', [
            'package_id' => $package->id,
            'month' => $month->format('Y-m'),
            'num_adults' => 1,
        ]));

        $response->assertOk()
            ->assertJsonPath("days.{$d(5)}", 'full')
            ->assertJsonPath("days.{$d(6)}", 'limited')
            ->assertJsonPath("days.{$d(9)}", 'blocked')
            ->assertJsonPath("days.{$d(12)}", 'available');
        $this->assertCount($month->daysInMonth, $response->json('days'));
    }

    public function test_calendar_respects_party_size(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create(['conservation_area_id' => $area->id, 'daily_capacity' => 4]);
        $day = now()->addMonthNoOverflow()->startOfMonth();

        $response = $this->getJson(route('booking.calendar', [
            'package_id' => $package->id, 'month' => $day->format('Y-m'), 'num_adults' => 5,
        ]));

        $response->assertOk()->assertJsonPath('days.' . $day->toDateString(), 'full');
    }

    public function test_calendar_can_return_two_months_from_a_query_string(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create(['conservation_area_id' => $area->id]);
        $month = now()->addMonthNoOverflow()->startOfMonth();

        // Query-string values arrive as strings, exactly as the browser sends them.
        $days = $this->getJson('/booking/calendar?package_id=' . $package->id . '&month=' . $month->format('Y-m') . '&months=2&num_adults=2&num_children=0')
            ->assertOk()
            ->json('days');

        $this->assertCount($month->daysInMonth + $month->copy()->addMonthNoOverflow()->daysInMonth, $days);
    }

    public function test_calendar_skips_past_days_and_requires_a_resource(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create(['conservation_area_id' => $area->id]);

        $days = $this->getJson(route('booking.calendar', [
            'package_id' => $package->id, 'month' => now()->format('Y-m'), 'num_adults' => 1,
        ]))->assertOk()->json('days');

        $this->assertArrayNotHasKey(now()->subDay()->toDateString(), $days);
        $this->assertArrayHasKey(now()->toDateString(), $days);

        $this->getJson(route('booking.calendar', ['month' => now()->format('Y-m'), 'num_adults' => 1]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('package_id');
    }

    public function test_quote_matches_stored_booking_price(): void
    {
        $area = ConservationArea::factory()->create();
        $package = Package::factory()->create([
            'conservation_area_id' => $area->id,
            'price_per_person' => 250,
            'price_per_person_foreigner' => 400,
        ]);

        $params = [
            'package_id' => $package->id,
            'check_in_date' => now()->addDays(20)->toDateString(),
            'check_out_date' => now()->addDays(22)->toDateString(),
            'num_adults' => 3,
        ];

        $this->getJson(route('booking.quote', $params + ['contact_nationality' => 'Malaysian']))
            ->assertOk()
            ->assertJson(['subtotal' => 750, 'tax' => 45, 'total' => 795, 'method' => 'legacy']);

        $this->getJson(route('booking.quote', $params + ['contact_nationality' => 'British']))
            ->assertOk()
            ->assertJsonPath('total', 1272);

        // The stored booking uses the same numbers.
        $this->post(route('booking.store'), $params + [
            'conservation_area_id' => $area->id,
            'booking_type' => 'package',
            'contact_name' => 'Jane Tan',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'num_children' => 0,
        ])->assertRedirect();

        $this->assertEquals(795, (float) Booking::latest('id')->first()->total_amount);
    }
}
