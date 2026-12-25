<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\User;
use App\Services\PreLaunch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Pre-launch mode: online booking closed to the public (on the server), an
 * "opening soon" notice on public pages, staff still able to book and test.
 */
class PreLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['booking.accommodation_only' => true]);
        Carbon::setTestNow('2026-06-01 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(ConservationArea $area, AccommodationType $acc): array
    {
        return [
            'conservation_area_id' => $area->id,
            'accommodation_type_id' => $acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Jane Tan',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-12',
            'num_adults' => 2,
            'num_children' => 0,
            'channel' => 'phone',
        ];
    }

    private function fixtures(): array
    {
        $area = ConservationArea::factory()->create();
        $acc = AccommodationType::factory()->create(['conservation_area_id' => $area->id, 'total_units' => 5, 'capacity' => 2]);

        return [$area, $acc];
    }

    private function turnOn(string $message = 'Opening in January. Call us to book.'): User
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($super)->put(route('admin.system-status.prelaunch.enable'), ['message' => $message])
            ->assertSessionHas('success');
        auth()->logout();
        $this->app->forgetScopedInstances();

        return $super;
    }

    public function test_off_by_default_and_booking_form_opens(): void
    {
        $this->assertFalse(app(PreLaunch::class)->isOn());
        $this->get(route('booking.create'))->assertOk()->assertDontSee('Online booking opens soon');
        $this->get(route('home'))->assertOk()->assertDontSee('Website announcement');
    }

    public function test_public_cannot_book_while_on(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->turnOn();

        $this->get(route('booking.create'))
            ->assertStatus(503)
            ->assertSee('Online booking opens soon')
            ->assertSee('Opening in January. Call us to book.')
            ->assertSee(config('site.contact.phone'))
            ->assertSee('noindex', false);

        $this->post(route('booking.store'), $this->payload($area, $acc))->assertStatus(503);
        $this->getJson(route('booking.availability'))->assertStatus(503)->assertJson(['prelaunch' => true]);
        $this->getJson(route('booking.calendar'))->assertStatus(503);
        $this->assertSame(0, Booking::count());
    }

    public function test_notice_on_public_pages_and_other_services_stay_open(): void
    {
        $this->turnOn();

        $this->get(route('home'))->assertOk()->assertSee('Online booking opens soon')->assertSee('Opening in January. Call us to book.');
        $this->get(route('enquiry.create'))->assertOk();
        $this->get(route('grievance.create'))->assertOk();
        $this->get(route('booking.track'))->assertOk();
        $this->get(route('booking.payment'))->assertOk();
    }

    public function test_homepage_leads_to_an_enquiry_until_booking_opens(): void
    {
        [$area] = $this->fixtures();
        $book = 'href="' . route('booking.create') . '"';
        $panel = '<form action="' . route('booking.create') . '"';

        $this->get(route('home'))->assertOk()->assertSee($panel, false)->assertSee('Book now');

        $this->turnOn();
        $this->get(route('home'))->assertOk()
            ->assertSee('<form action="' . route('enquiry.create') . '"', false)
            ->assertSee('Send an enquiry')
            ->assertDontSee($panel, false)->assertDontSee('Book now');

        // The panel's choices are ones the enquiry form preselects.
        $this->get(route('enquiry.create', ['destination' => $area->slug, 'type' => 'transport']))->assertOk()
            ->assertViewHas('preDestination', $area->short_name)->assertViewHas('preType', 'transport');
        $this->get(route('enquiry.create') . '?destination=&type=')->assertOk()->assertViewHas('preDestination', null);
    }

    public function test_staff_can_still_book_and_preview_the_form(): void
    {
        [$area, $acc] = $this->fixtures();
        $this->turnOn();
        $staff = User::factory()->create(['role' => 'staff', 'all_areas' => true]);

        $this->actingAs($staff)->get(route('booking.create'))->assertOk()->assertSee('Pre-launch mode is on');
        $this->actingAs($staff)->post(route('admin.bookings.store'), $this->payload($area, $acc))->assertRedirect();
        $this->assertSame('admin', Booking::sole()->source);
    }

    public function test_signed_in_guests_are_still_blocked(): void
    {
        $this->turnOn();
        $guest = User::factory()->create(['role' => 'user']);

        $this->actingAs($guest)->get(route('booking.create'))->assertStatus(503);
    }

    public function test_launch_reopens_booking_and_is_audited(): void
    {
        $super = $this->turnOn();
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_PRELAUNCH_ON, 'user_id' => $super->id]);

        $this->actingAs($super)->get(route('admin.system-status.index'))->assertOk()->assertSee('Launch: open online booking');
        $this->actingAs($super)->delete(route('admin.system-status.prelaunch.disable'))->assertSessionHas('success');
        auth()->logout();
        $this->app->forgetScopedInstances();

        $this->get(route('booking.create'))->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_PRELAUNCH_OFF, 'user_id' => $super->id]);
    }

    public function test_message_can_be_changed_while_on(): void
    {
        $super = $this->turnOn();
        $since = app(PreLaunch::class)->settings()['since'];

        Carbon::setTestNow('2026-06-02 10:00:00');
        $this->actingAs($super)->put(route('admin.system-status.prelaunch.enable'), ['message' => 'Now opening in February.'])
            ->assertSessionHas('success');
        $this->app->forgetScopedInstances();

        $this->assertSame('Now opening in February.', app(PreLaunch::class)->message());
        $this->assertSame($since, app(PreLaunch::class)->settings()['since']);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_PRELAUNCH_UPDATED]);
    }

    public function test_only_super_admins_switch_it(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'all_areas' => true]);

        $this->actingAs($admin)->get(route('admin.system-status.index'))->assertOk()->assertSee('Only Super Admins can turn this on or off.');
        $this->actingAs($admin)->put(route('admin.system-status.prelaunch.enable'), ['message' => 'x'])->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.system-status.prelaunch.disable'))->assertForbidden();
        auth()->logout();
        $this->put(route('admin.system-status.prelaunch.enable'), ['message' => 'x'])->assertRedirect(route('login'));

        $this->app->forgetScopedInstances();
        $this->assertFalse(app(PreLaunch::class)->isOn());
    }
}
