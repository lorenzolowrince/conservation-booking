<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\SitePageView;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\Visits\Period;
use App\Services\Visits\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Website Visits, phase 3: how a guest found the website, on their booking,
 * and the steps from a visit to a booking (docs/website-visits.md).
 */
class WebsiteVisitsBookingsTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    private const IP = '203.0.113.7';

    protected function setUp(): void
    {
        parent::setUp();
        config(['booking.accommodation_only' => true]);
        Carbon::setTestNow('2026-06-01 02:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function hit(string $path, string $referrer = '', string $ip = self::IP): void
    {
        $this->call('POST', '/v', [], [], [], [
            'CONTENT_TYPE' => 'text/plain', 'HTTP_USER_AGENT' => self::UA, 'REMOTE_ADDR' => $ip, 'HTTP_ORIGIN' => 'http://localhost',
        ], json_encode(['k' => 'pv', 'u' => 'http://localhost' . $path, 'r' => $referrer, 'p' => substr(md5($path . microtime()), 0, 12)]))->assertStatus(202);
    }

    private function book(ConservationArea $area, AccommodationType $acc, string $email = 'jane@example.com', string $ip = self::IP)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => self::UA])->post(route('booking.store'), [
            'conservation_area_id' => $area->id,
            'accommodation_type_id' => $acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Jane Tan',
            'contact_email' => $email,
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-12',
            'num_adults' => 2,
            'num_children' => 0,
        ]);
    }

    private function fixtures(): array
    {
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'total_units' => 5, 'capacity' => 2]);

        return [$area, $acc];
    }

    public function test_a_booking_records_how_the_guest_found_the_website(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->hit('/?utm_source=facebook&utm_medium=social&utm_campaign=june-promo', 'https://l.facebook.com/');
        $this->hit('/booking/create', 'http://localhost/');

        $this->book($area, $acc)->assertRedirect();

        $booking = Booking::sole();
        $this->assertSame('social', $booking->visit_channel);
        $this->assertSame('facebook.com', $booking->visit_referrer);
        $this->assertSame('june-promo', $booking->visit_campaign);
        $this->assertFalse(\Schema::hasColumn('bookings', 'visit_id'), 'bookings are never linked to a visit record');
    }

    public function test_the_last_visit_that_did_not_come_in_directly_wins(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->hit('/', 'https://www.google.com/');
        Carbon::setTestNow(now()->addHour());
        $this->hit('/booking/create'); // came back by typing the address

        $this->book($area, $acc);

        $this->assertSame('organic', Booking::sole()->visit_channel);
    }

    public function test_nothing_is_recorded_without_a_counted_visit(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->hit('/', 'https://www.google.com/', '198.51.100.1'); // someone else

        $this->book($area, $acc)->assertRedirect();

        $this->assertNull(Booking::sole()->visit_channel);
    }

    public function test_staff_see_it_on_the_booking(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->hit('/', 'https://www.google.com/');
        $this->book($area, $acc);
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);

        $this->actingAs($admin)->get(route('admin.bookings.show', Booking::sole()))
            ->assertOk()->assertSee('Found the website via Search (google.com)');
    }

    public function test_funnel_steps(): void
    {
        [$area, $acc] = $this->fixtures();
        // Visitor 1: browses, opens the form, books.
        $this->hit('/', 'https://www.google.com/');
        $this->hit('/destinations/danum-valley');
        $this->hit('/booking/create');
        $this->hit('/booking/confirmation/DVCA2026');
        // Visitor 2: browses only. Visitor 3: home page only.
        $this->hit('/areas/maliau-basin', '', '198.51.100.2');
        $this->hit('/', '', '198.51.100.3');
        Carbon::setTestNow(now()->addMinute());

        $funnel = collect((new Report(Period::fromRequest(new Request(['period' => 'today']), 'Asia/Kuala_Lumpur')))->funnel())->pluck('visits', 'key');

        $this->assertSame(['visits' => 3, 'browsed' => 2, 'form' => 1, 'sent' => 1], $funnel->all());
    }

    public function test_bookings_by_channel_on_website_visits_and_in_reports(): void
    {
        [$area, $acc] = $this->fixtures();
        [$otherArea, $otherAcc] = $this->fixtures();
        $this->hit('/', 'https://www.google.com/');
        $this->book($area, $acc);
        $this->book($otherArea, $otherAcc, 'other@example.com', '198.51.100.9'); // not counted: "Not known"
        Booking::where('contact_email', 'jane@example.com')->update(['status' => 'confirmed']);
        Carbon::setTestNow(now()->addMinute());

        $super = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($super)->get(route('admin.visits.index', ['period' => 'today']))
            ->assertOk()
            ->assertSee('Booking requests by channel')
            ->assertSeeInOrder(['Search', '1', '1', '0'])
            ->assertSee('Not known');

        // Limited to the areas whose bookings the user may see.
        $areaAdmin = User::factory()->create(['role' => 'admin', 'all_areas' => false]);
        $areaAdmin->areas()->attach($otherArea->id);
        $rows = (new Report(Period::fromRequest(new Request(['period' => 'today']), 'Asia/Kuala_Lumpur')))
            ->bookingsByChannel(app(\App\Services\AccessControl::class)->areaIds($areaAdmin, 'bookings.view'));
        $this->assertSame(['Not known'], $rows->pluck('label')->all());

        $this->actingAs($super)->get(route('admin.reports.index'))
            ->assertOk()->assertSee('Website bookings by channel')->assertSee('How the guest found the website');
    }

    public function test_viewers_without_bookings_access_see_no_booking_figures(): void
    {
        $user = User::factory()->create(['role' => 'viewer', 'all_areas' => true]);
        $role = \App\Models\Role::where('key', 'viewer')->first();
        $role->permissions()->detach(\App\Models\Permission::where('key', 'bookings.view')->value('id'));

        $this->actingAs($user)->get(route('admin.visits.index'))
            ->assertOk()->assertSee('Booking figures are not part of your access.');
    }
}
