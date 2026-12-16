<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Public and admin bookings: one set of records, one availability, source
 * tracking, duplicate prevention and the admin list.
 */
class BookingChannelsTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $area;
    private AccommodationType $acc;

    protected function setUp(): void
    {
        parent::setUp();
        config(['booking.accommodation_only' => true]); // these tests book rooms directly (switched off by default)
        Carbon::setTestNow('2026-06-01 10:00:00');

        $this->area = ConservationArea::factory()->create();
        $this->acc = AccommodationType::factory()->create([
            'conservation_area_id' => $this->area->id,
            'total_units' => 2,
            'capacity' => 2,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'conservation_area_id' => $this->area->id,
            'accommodation_type_id' => $this->acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Jane Tan',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => '2026-07-10',
            'check_out_date' => '2026-07-12',
            'num_adults' => 2,
            'num_children' => 0,
        ], $overrides);
    }

    private function staff(string $role = 'staff'): User
    {
        return User::factory()->create(['role' => $role, 'all_areas' => true]);
    }

    public function test_public_booking_is_recorded_with_public_source(): void
    {
        $this->post(route('booking.store'), $this->payload())->assertRedirect();

        $booking = Booking::sole();
        $this->assertSame('public', $booking->source);
        $this->assertNull($booking->created_by);
        $this->assertNull($booking->channel);
        $this->assertMatchesRegularExpression('/^[A-Z]+\d{8}[0-9A-F]{6}$/', $booking->booking_ref);
    }

    public function test_admin_booking_records_source_channel_creator_and_links_the_guest_account(): void
    {
        $staff = $this->staff();
        $guest = User::factory()->create(['role' => 'user', 'email' => 'Jane@Example.com']);

        $this->actingAs($staff)->post(route('admin.bookings.store'), $this->payload(['channel' => 'phone']))
            ->assertRedirect();

        $booking = Booking::sole();
        $this->assertSame('admin', $booking->source);
        $this->assertSame('phone', $booking->channel);
        $this->assertSame($staff->id, $booking->created_by);
        $this->assertSame($guest->id, $booking->user_id, 'linked to the guest, not the staff member');
        $this->assertDatabaseHas('activity_logs', [
            'action' => ActivityLog::ACTION_BOOKING_CREATED,
            'subject_id' => $booking->id,
            'user_id' => $staff->id,
        ]);
    }

    public function test_admin_booking_without_a_guest_account_has_no_user(): void
    {
        $this->actingAs($this->staff())->post(route('admin.bookings.store'), $this->payload(['channel' => 'walk_in']));

        $this->assertNull(Booking::sole()->user_id);
    }

    public function test_both_channels_appear_in_one_admin_list_and_filter_by_source(): void
    {
        $this->post(route('booking.store'), $this->payload(['contact_name' => 'Public Guest', 'contact_email' => 'p@example.com']));
        $admin = $this->staff('admin');
        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->payload(['contact_name' => 'Phone Guest', 'contact_email' => 'f@example.com', 'channel' => 'phone']));

        $this->assertSame(2, Booking::count());

        $this->get(route('admin.bookings.index'))
            ->assertOk()->assertSee('Public Guest')->assertSee('Phone Guest')->assertSee('Telephone');

        $this->get(route('admin.bookings.index', ['source' => 'public']))
            ->assertSee('Public Guest')->assertDontSee('Phone Guest');

        $this->get(route('admin.bookings.index', ['source' => 'admin']))
            ->assertSee('Phone Guest')->assertDontSee('Public Guest');
    }

    public function test_public_and_admin_bookings_share_availability(): void
    {
        // 2 units of 2 people. A public booking for 4 takes both.
        $this->post(route('booking.store'), $this->payload(['num_adults' => 4]))->assertRedirect();

        // Staff cannot book the same nights...
        $this->actingAs($this->staff())->post(route('admin.bookings.store'), $this->payload(['contact_email' => 'other@example.com', 'channel' => 'phone']))
            ->assertSessionHasErrors('availability');
        $this->assertSame(1, Booking::count());

        // ...and the public availability endpoint agrees.
        auth()->logout();
        $this->getJson(route('booking.availability', [
            'accommodation_type_id' => $this->acc->id, 'check_in_date' => '2026-07-11', 'check_out_date' => '2026-07-12', 'num_adults' => 1,
        ]))->assertJson(['available' => false]);
    }

    public function test_admin_booking_takes_places_from_the_public_site(): void
    {
        $this->actingAs($this->staff())->post(route('admin.bookings.store'), $this->payload(['num_adults' => 4, 'channel' => 'email']))
            ->assertRedirect();
        auth()->logout();

        $this->post(route('booking.store'), $this->payload(['contact_email' => 'late@example.com']))
            ->assertSessionHasErrors('availability');
        $this->assertSame(1, Booking::count());
    }

    public function test_duplicate_public_booking_is_rejected(): void
    {
        $this->post(route('booking.store'), $this->payload(['num_adults' => 1]))->assertRedirect();

        $this->post(route('booking.store'), $this->payload(['num_adults' => 1, 'contact_email' => 'JANE@example.com']))
            ->assertSessionHasErrors(['availability' => 'You already have a booking for these dates. Please check your email for the booking reference, or use Track Booking.']);

        $this->assertSame(1, Booking::count());
    }

    public function test_duplicate_check_applies_to_day_visits_without_capacity(): void
    {
        $data = $this->payload(['booking_type' => 'day_trip', 'accommodation_type_id' => null, 'check_out_date' => '2026-07-10', 'num_adults' => 2]) + $this->dayVisitProfile();

        $this->post(route('booking.store'), $data)->assertRedirect();
        $this->post(route('booking.store'), $data)->assertSessionHasErrors('availability');

        $this->assertSame(1, Booking::count());
    }

    public function test_a_cancelled_booking_is_not_a_duplicate(): void
    {
        $this->post(route('booking.store'), $this->payload(['num_adults' => 1]));
        Booking::sole()->update(['status' => 'cancelled']);

        $this->post(route('booking.store'), $this->payload(['num_adults' => 1]))->assertRedirect();
        $this->assertSame(2, Booking::count());
    }

    public function test_admin_duplicate_names_the_existing_booking_and_needs_an_override(): void
    {
        $this->post(route('booking.store'), $this->payload(['num_adults' => 1]));
        $existing = Booking::sole();

        $staff = $this->staff();
        $this->actingAs($staff)->post(route('admin.bookings.store'), $this->payload(['num_adults' => 1, 'channel' => 'phone']))
            ->assertSessionHasErrors(['availability' => "Booking {$existing->booking_ref} (Jane Tan, pending) already exists for this guest, area and dates. Tick \"Override\" to create another one anyway."]);

        $admin = $this->staff('admin');
        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->payload([
            'num_adults' => 1, 'channel' => 'phone', 'override' => 1, 'override_reason' => 'Second room for the same family',
        ]))->assertRedirect();

        $this->assertSame(2, Booking::count());
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_BOOKING_OVERRIDE, 'reason' => 'Second room for the same family']);
    }

    public function test_cancelling_frees_the_places_and_reactivating_rechecks(): void
    {
        $this->post(route('booking.store'), $this->payload(['num_adults' => 4]));
        $first = Booking::sole();
        $admin = $this->staff('admin');

        $this->actingAs($admin)->patch(route('admin.bookings.status', $first), ['status' => 'cancelled', 'reason' => 'Guest cancelled']);

        // Places are back: someone else can book.
        $this->actingAs($admin)->post(route('admin.bookings.store'), $this->payload(['num_adults' => 4, 'contact_email' => 'next@example.com', 'channel' => 'walk_in']))
            ->assertRedirect();

        // The cancelled booking cannot come back over the top of it.
        $this->actingAs($admin)->patch(route('admin.bookings.status', $first), ['status' => 'confirmed'])
            ->assertSessionHas('error');
        $this->assertSame('cancelled', $first->fresh()->status);
    }

    public function test_admin_check_endpoint_reports_availability_overlaps_duplicates_and_price(): void
    {
        $this->post(route('booking.store'), $this->payload(['num_adults' => 2]));
        $existing = Booking::sole();
        $staff = $this->staff();

        $this->actingAs($staff)->postJson(route('admin.bookings.check'), $this->payload(['num_adults' => 2]))
            ->assertOk()
            ->assertJson([
                'ready' => true,
                'availability' => ['available' => true, 'accommodation' => ['remaining_units' => 1]],
                'duplicate' => ['ref' => $existing->booking_ref],
                'overlapping' => [['ref' => $existing->booking_ref, 'pax' => 2]],
            ])
            ->assertJsonPath('quote.method', 'legacy');

        $this->actingAs($staff)->postJson(route('admin.bookings.check'), ['conservation_area_id' => $this->area->id])
            ->assertJson(['ready' => false]);
    }

    public function test_staff_can_edit_guest_details_and_it_is_logged(): void
    {
        $this->post(route('booking.store'), $this->payload());
        $booking = Booking::sole();
        $staff = $this->staff();

        $this->actingAs($staff)->patch(route('admin.bookings.details', $booking), [
            'contact_name' => 'Jane Tan-Lee',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60111111111',
            'contact_nationality' => 'Malaysian',
            'special_requests' => 'Vegetarian',
        ])->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame('Jane Tan-Lee', $booking->contact_name);
        $log = ActivityLog::where('action', ActivityLog::ACTION_BOOKING_UPDATED)->sole();
        $this->assertSame($staff->id, $log->user_id);
        $this->assertSame('Jane Tan', $log->changes['before']['contact_name']);
        $this->assertSame('+60111111111', $log->changes['after']['contact_phone']);
    }

    public function test_customers_cannot_reach_admin_booking_actions(): void
    {
        $this->post(route('booking.store'), $this->payload());
        $booking = Booking::sole();
        $customer = User::factory()->create(['role' => 'user']);

        $this->actingAs($customer)->post(route('admin.bookings.store'), $this->payload(['contact_email' => 'x@example.com']))->assertForbidden();
        $this->actingAs($customer)->patch(route('admin.bookings.details', $booking), ['contact_name' => 'Hacked'])->assertForbidden();
        $this->actingAs($customer)->postJson(route('admin.bookings.check'), $this->payload())->assertForbidden();
        $this->actingAs($this->staff())->patch(route('admin.bookings.status', $booking), ['status' => 'confirmed'])->assertForbidden();
    }

    public function test_list_filters_and_summary(): void
    {
        Booking::factory()->create(['conservation_area_id' => $this->area->id, 'accommodation_type_id' => $this->acc->id, 'contact_name' => 'July Stay', 'check_in_date' => '2026-07-01', 'check_out_date' => '2026-07-03', 'status' => 'confirmed']);
        Booking::factory()->create(['conservation_area_id' => $this->area->id, 'contact_name' => 'August Stay', 'check_in_date' => '2026-08-01', 'check_out_date' => '2026-08-03', 'status' => 'pending']);
        Booking::factory()->create(['conservation_area_id' => $this->area->id, 'contact_name' => 'Gone Guest', 'check_in_date' => '2026-07-02', 'check_out_date' => '2026-07-04', 'status' => 'cancelled']);

        $admin = $this->staff('admin');

        $this->actingAs($admin)->get(route('admin.bookings.index', ['from' => '2026-07-02', 'to' => '2026-07-31']))
            ->assertSee('July Stay')->assertSee('Gone Guest')->assertDontSee('August Stay')
            ->assertViewHas('stats', fn ($s) => $s['total'] === 2 && $s['confirmed'] === 1 && $s['cancelled'] === 1 && $s['pending'] === 0)
            // Night of 2 July: the confirmed stay uses 1 of the 2 units.
            ->assertViewHas('capacity', fn ($c) => $c['units'] === ['free' => 1, 'total' => 2]);

        $this->actingAs($admin)->get(route('admin.bookings.index', ['resource' => "accommodation:{$this->acc->id}"]))
            ->assertSee('July Stay')->assertDontSee('August Stay');
    }

    public function test_active_imported_rows_get_the_availability_check(): void
    {
        $this->post(route('booking.store'), $this->payload(['num_adults' => 4]));

        $import = new \App\Imports\BookingsImport();
        $row = fn (array $o) => collect(array_merge([
            'conservation_area' => $this->area->code,
            'accommodation_type' => $this->acc->name,
            'contact_name' => 'Imported Guest', 'contact_email' => 'imp@example.com', 'contact_phone' => '0123', 'contact_nationality' => 'Malaysian',
            'booking_type' => 'accommodation_only', 'check_in_date' => '2026-07-10', 'check_out_date' => '2026-07-12',
            'num_adults' => '2', 'subtotal' => '100',
        ], $o));
        $this->actingAs($this->staff('admin'));
        $import->collection(collect([$row(['status' => 'confirmed']), $row(['status' => 'completed', 'contact_name' => 'Old Guest'])]));

        $this->assertSame(1, $import->imported, 'the completed (historical) row is imported');
        $this->assertStringContainsString('Not imported', $import->errors[0]);
        $this->assertSame('import', Booking::where('contact_name', 'Old Guest')->value('source'));
    }
}
