<?php

namespace Tests\Feature;

use App\Mail\BookingGuestMail;
use App\Mail\NewBookingAlertMail;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\User;
use App\Services\BookingMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Booking emails to guests and staff (docs/booking-emails.md). */
class BookingEmailsTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $area;

    private ConservationArea $other;

    private AccommodationType $acc;

    protected function setUp(): void
    {
        parent::setUp();
        config(['booking.accommodation_only' => true]); // these tests book rooms directly (switched off by default)
        $this->area = ConservationArea::factory()->create(['contact_email' => 'danum@example.com']);
        $this->other = ConservationArea::factory()->create();
        $this->acc = AccommodationType::factory()->create([
            'conservation_area_id' => $this->area->id, 'total_units' => 3, 'capacity' => 4, 'is_active' => true,
        ]);
    }

    private function publicBooking(): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('booking.store'), [
            'conservation_area_id' => $this->area->id,
            'accommodation_type_id' => $this->acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Jane Tan',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => now()->addDays(31)->toDateString(),
            'check_out_date' => now()->addDays(33)->toDateString(),
            'num_adults' => 2,
            'num_children' => 0,
        ]);
    }

    private function booking(array $attrs = []): Booking
    {
        return Booking::factory()->create($attrs + [
            'conservation_area_id' => $this->area->id,
            'accommodation_type_id' => $this->acc->id,
            'package_id' => null,
            'contact_email' => 'guest@example.com',
            'status' => 'pending',
            'check_in_date' => now()->addDays(40)->toDateString(),
            'check_out_date' => now()->addDays(42)->toDateString(),
            'num_adults' => 2,
            'num_children' => 0,
        ]);
    }

    private function staff(string $role, ?ConservationArea $area = null, bool $active = true): User
    {
        $u = User::factory()->create(['role' => $role, 'is_active' => $active]);
        if ($area) {
            $u->areas()->attach($area->id);
        }

        return $u;
    }

    public function test_public_booking_emails_the_guest_and_the_areas_admins(): void
    {
        Mail::fake();
        $super = $this->staff(User::ROLE_SUPER_ADMIN);
        $areaAdmin = $this->staff('admin', $this->area);
        $otherAdmin = $this->staff('admin', $this->other);
        $areaStaff = $this->staff('staff', $this->area);
        $inactive = $this->staff('admin', $this->area, false);

        $this->publicBooking()->assertSessionDoesntHaveErrors();
        $booking = Booking::firstOrFail();

        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->hasTo('jane@example.com') && $m->kind === BookingMailer::RECEIVED);
        // One alert per staff member, so a rejected address cannot block the rest.
        Mail::assertSent(NewBookingAlertMail::class, 2);
        foreach ([$super, $areaAdmin] as $user) {
            Mail::assertSent(NewBookingAlertMail::class, fn ($m) => $m->hasTo(strtolower($user->email)) && count($m->to) === 1);
        }
        Mail::assertNotSent(NewBookingAlertMail::class, fn ($m) => $m->hasTo(strtolower($otherAdmin->email))
            || $m->hasTo(strtolower($areaStaff->email)) || $m->hasTo(strtolower($inactive->email)));
        $this->assertSame(3, ActivityLog::where('action', ActivityLog::ACTION_EMAIL_SENT)->where('subject_id', $booking->id)->count());
    }

    public function test_admin_created_booking_emails_the_guest_unless_unticked(): void
    {
        Mail::fake();
        $admin = $this->staff(User::ROLE_SUPER_ADMIN);
        $data = [
            'conservation_area_id' => $this->area->id,
            'accommodation_type_id' => $this->acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Walk In',
            'contact_email' => 'walkin@example.com',
            'contact_phone' => '+60123456789',
            'contact_nationality' => 'Malaysian',
            'check_in_date' => now()->addDays(10)->toDateString(),
            'check_out_date' => now()->addDays(11)->toDateString(),
            'num_adults' => 1,
        ];

        $this->actingAs($admin)->post(route('admin.bookings.store'), $data + ['notify_guest' => '0'])->assertSessionDoesntHaveErrors();
        Mail::assertNothingSent();

        $this->actingAs($admin)->post(route('admin.bookings.store'), ['notify_guest' => '1', 'contact_email' => 'second@example.com', 'contact_name' => 'Second Guest'] + $data)->assertSessionDoesntHaveErrors();
        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->hasTo('second@example.com') && $m->kind === BookingMailer::RECEIVED);
        Mail::assertNotSent(NewBookingAlertMail::class);
    }

    public function test_confirming_and_cancelling_email_the_guest(): void
    {
        Mail::fake();
        $admin = $this->staff(User::ROLE_SUPER_ADMIN);
        $booking = $this->booking();

        $this->actingAs($admin)->patch(route('admin.bookings.status', $booking), ['status' => 'confirmed', 'notify_guest' => '1']);
        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->kind === BookingMailer::CONFIRMED && $m->hasTo('guest@example.com'));

        $this->actingAs($admin)->patch(route('admin.bookings.status', $booking), ['status' => 'cancelled', 'reason' => 'Guest asked', 'notify_guest' => '1']);
        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->kind === BookingMailer::CANCELLED);

        Mail::assertSentCount(2);
    }

    public function test_completed_status_and_unticked_box_send_nothing(): void
    {
        Mail::fake();
        $admin = $this->staff(User::ROLE_SUPER_ADMIN);
        $booking = $this->booking(['status' => 'confirmed']);

        $this->actingAs($admin)->patch(route('admin.bookings.status', $booking), ['status' => 'completed']);
        $other = $this->booking();
        $this->actingAs($admin)->patch(route('admin.bookings.status', $other), ['status' => 'confirmed', 'notify_guest' => '0']);

        Mail::assertNothingSent();
    }

    public function test_rescheduling_emails_the_new_details(): void
    {
        Mail::fake();
        $admin = $this->staff(User::ROLE_SUPER_ADMIN);
        $booking = $this->booking(['status' => 'confirmed']);

        $this->actingAs($admin)->patch(route('admin.bookings.reschedule', $booking), [
            'accommodation_type_id' => $this->acc->id,
            'check_in_date' => now()->addDays(50)->toDateString(),
            'check_out_date' => now()->addDays(52)->toDateString(),
            'num_adults' => 2,
        ])->assertSessionDoesntHaveErrors();

        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->kind === BookingMailer::CHANGED);
    }

    public function test_every_email_renders(): void
    {
        $booking = $this->booking();
        config(['app.name' => 'Some App Name']);
        foreach (array_keys(BookingMailer::SUBJECTS) as $kind) {
            $mail = new BookingGuestMail($booking, $kind);
            $html = $mail->render();
            $this->assertStringContainsString($booking->booking_ref, $html, $kind);
            // Borneo Refugia Adventure name, logo and colours.
            $mail->assertFrom(config('mail.from.address'), 'Borneo Refugia Adventure');
            $this->assertStringContainsString('images/brand/borneo-refugia-mark.png', $html, $kind);
            $this->assertStringContainsString('background-color: #0e1c13', $html, $kind);
            $this->assertStringNotContainsString('Some App Name', $html, $kind);
            $this->assertStringNotContainsString('Yayasan Sabah Conservation', $html, $kind);
            $mail->assertDontSeeInText('Some App Name');
        }
        $alert = new NewBookingAlertMail($booking);
        $alert->assertFrom(config('mail.from.address'), 'Borneo Refugia Adventure');
        $alert->assertSeeInHtml('background-color: #0e1c13', false); // logo and website colours
        $alert->assertSeeInHtml('images/brand/borneo-refugia-mark.png', false);
        $alert->assertDontSeeInHtml('Some App Name');
        $alert->assertDontSeeInText('Some App Name');
        $html = $alert->render();
        $this->assertStringContainsString('guest@example.com', $html);
        $this->assertStringContainsString(route('admin.bookings.show', $booking), $html);
    }

    public function test_the_emailed_link_opens_the_booking_on_another_device(): void
    {
        $booking = $this->booking();

        $this->get(route('booking.confirmation', $booking->booking_ref))->assertRedirect();
        $this->get(BookingMailer::viewUrl($booking))->assertOk()->assertSee($booking->booking_ref);

        // A tampered link does not.
        $this->flushSession();
        $this->get(BookingMailer::viewUrl($booking) . 'x')->assertRedirect();
    }

    public function test_a_failed_send_is_queued_for_retry(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 2, 'queue.default' => 'database']);
        $booking = $this->booking();

        app(BookingMailer::class)->received($booking);

        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_EMAIL_FAILED)->where('subject_id', $booking->id)->exists());
    }

    public function test_emails_can_be_switched_off(): void
    {
        Mail::fake();
        config(['booking.emails' => false]);
        $this->staff(User::ROLE_SUPER_ADMIN);

        $this->publicBooking()->assertSessionDoesntHaveErrors();

        Mail::assertNothingSent();
    }

    public function test_pending_bookings_are_kept_when_there_is_no_hold_window(): void
    {
        Mail::fake();
        config(['booking.pending_hold_minutes' => 0]);
        $booking = $this->booking();
        $booking->forceFill(['created_at' => now()->subDays(3)])->save();

        $this->artisan('bookings:expire-stale')->assertSuccessful();

        $this->assertSame('pending', $booking->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_a_lapsed_request_emails_the_guest_when_a_hold_window_is_set(): void
    {
        Mail::fake();
        config(['booking.pending_hold_minutes' => 60]);
        $booking = $this->booking();
        $booking->forceFill(['created_at' => now()->subHours(3)])->save();

        $this->artisan('bookings:expire-stale')->assertSuccessful();

        $this->assertSame('cancelled', $booking->fresh()->status);
        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->kind === BookingMailer::LAPSED);
    }
}
