<?php

namespace Tests\Feature;

use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Checkpoint 3: named rooms with no double-booking of a room, and payment
 * records that drive the payment status.
 */
class RoomsAndPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $area;
    private ConservationArea $otherArea;
    private AccommodationType $chalet;
    private AccommodationType $hostel;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-01 10:00:00');

        $this->area = ConservationArea::factory()->create(['code' => 'AAA']);
        $this->otherArea = ConservationArea::factory()->create(['code' => 'BBB']);
        $this->chalet = AccommodationType::factory()->create(['conservation_area_id' => $this->area->id, 'name' => 'Chalet', 'capacity' => 2, 'total_units' => 3, 'is_active' => true]);
        $this->hostel = AccommodationType::factory()->create(['conservation_area_id' => $this->area->id, 'name' => 'Hostel', 'capacity' => 4, 'total_units' => 1, 'is_active' => true]);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->admin->areas()->attach($this->area->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rooms(AccommodationType $type, int $n): array
    {
        return collect(range(1, $n))->map(fn ($i) => AccommodationUnit::create([
            'accommodation_type_id' => $type->id, 'name' => "{$type->name} {$i}", 'sort_order' => $i,
        ]))->all();
    }

    private function booking(string $in, string $out, array $extra = []): Booking
    {
        return Booking::factory()->create(array_merge([
            'conservation_area_id' => $this->area->id,
            'accommodation_type_id' => $this->chalet->id,
            'booking_type' => 'accommodation_only',
            'check_in_date' => $in,
            'check_out_date' => $out,
            'num_adults' => 2,
            'num_children' => 0,
            'status' => 'confirmed',
            'total_amount' => 500,
        ], $extra));
    }

    private function pay(Booking $booking, float $amount, string $type = 'payment', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post(route('admin.bookings.payments.store', $booking), [
            'type' => $type, 'amount' => $amount, 'method' => 'bank_transfer', 'paid_on' => '2026-06-01', 'reference' => 'TRX1',
        ]);
    }

    // ---- managing rooms ------------------------------------------------

    public function test_admin_adds_rooms_singly_and_as_a_series(): void
    {
        $this->actingAs($this->admin)->post(route('admin.rooms.store', $this->chalet), ['mode' => 'series', 'prefix' => 'Chalet', 'from' => 1, 'to' => 3])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.rooms.store', $this->chalet), ['mode' => 'single', 'name' => 'Riverside'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.rooms.store', $this->chalet), ['mode' => 'single', 'name' => 'chalet 2'])
            ->assertSessionHasErrors('name');

        $this->assertSame(['Chalet 1', 'Chalet 2', 'Chalet 3', 'Riverside'], $this->chalet->units()->pluck('name')->all());
        $this->assertSame($this->area->id, (int) AccommodationUnit::first()->conservation_area_id);
        $this->actingAs($this->admin)->get(route('admin.rooms.index', $this->chalet))->assertOk()
            ->assertSee('Chalet 3')->assertSee('4 rooms in use, but bookings are accepted for 3');
    }

    public function test_matching_the_unit_count_to_the_rooms(): void
    {
        [$r1] = $this->rooms($this->chalet, 2);
        $r1->update(['is_active' => false]);

        $this->actingAs($this->admin)->patch(route('admin.rooms.match-count', $this->chalet))->assertSessionHas('success');
        $this->assertSame(1, (int) $this->chalet->fresh()->total_units);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_RECORD_UPDATED, 'subject_id' => $this->chalet->id]);
    }

    public function test_staff_and_viewers_cannot_manage_rooms_and_other_areas_are_refused(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $staff->areas()->attach($this->area->id);
        [$room] = $this->rooms($this->chalet, 1);

        $this->actingAs($staff)->get(route('admin.rooms.index', $this->chalet))->assertOk();
        $this->actingAs($staff)->post(route('admin.rooms.store', $this->chalet), ['mode' => 'single', 'name' => 'X'])->assertForbidden();
        $this->actingAs($staff)->patch(route('admin.rooms.update', $room), ['name' => 'X'])->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.rooms.destroy', $room))->assertForbidden();

        $otherType = AccommodationType::factory()->create(['conservation_area_id' => $this->otherArea->id]);
        $this->actingAs($this->admin)->get(route('admin.rooms.index', $otherType))->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.rooms.store', $otherType), ['mode' => 'single', 'name' => 'X'])->assertForbidden();
    }

    public function test_a_room_that_was_used_is_kept_but_can_be_taken_out_of_use(): void
    {
        [$room, $unused] = $this->rooms($this->chalet, 2);
        $booking = $this->booking('2026-07-01', '2026-07-03');
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $booking), ['rooms' => [$room->id]]);

        $this->actingAs($this->admin)->delete(route('admin.rooms.destroy', $room))->assertSessionHas('error');
        $this->assertNotNull($room->fresh());
        $this->actingAs($this->admin)->patch(route('admin.rooms.update', $room), ['name' => $room->name, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($room->fresh()->is_active);

        $this->actingAs($this->admin)->delete(route('admin.rooms.destroy', $unused))->assertSessionHas('success');
        $this->assertNull($unused->fresh());
    }

    // ---- giving rooms to bookings -----------------------------------------

    public function test_a_room_cannot_be_given_to_two_overlapping_bookings(): void
    {
        [$r1, $r2] = $this->rooms($this->chalet, 2);
        $first = $this->booking('2026-07-01', '2026-07-04');
        $overlap = $this->booking('2026-07-03', '2026-07-05');
        $backToBack = $this->booking('2026-07-04', '2026-07-06');

        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $first), ['rooms' => [$r1->id]])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $overlap), ['rooms' => [$r1->id]])
            ->assertSessionHasErrors(['rooms' => "Chalet 1 is already given to booking {$first->booking_ref} (01 Jul – 04 Jul 2026)."]);
        $this->assertSame([], $overlap->rooms()->pluck('name')->all());

        // Leaving on the 4th and arriving on the 4th is fine.
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $backToBack), ['rooms' => [$r1->id]])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $overlap), ['rooms' => [$r2->id]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_ROOMS_ASSIGNED, 'subject_id' => $first->id]);
    }

    public function test_a_cancelled_booking_does_not_hold_its_room(): void
    {
        [$r1] = $this->rooms($this->chalet, 1);
        $old = $this->booking('2026-07-01', '2026-07-04', ['status' => 'cancelled']);
        \Illuminate\Support\Facades\DB::table('booking_rooms')->insert(['booking_id' => $old->id, 'accommodation_unit_id' => $r1->id, 'created_at' => now(), 'updated_at' => now()]);
        $new = $this->booking('2026-07-02', '2026-07-03');

        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $new), ['rooms' => [$r1->id]])->assertSessionHasNoErrors();
    }

    public function test_suggestion_is_the_first_free_rooms_for_the_party(): void
    {
        [$r1, $r2, $r3] = $this->rooms($this->chalet, 3);
        $taken = $this->booking('2026-07-01', '2026-07-03');
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $taken), ['rooms' => [$r1->id]]);
        $r2->update(['is_active' => false]);
        $this->chalet->update(['total_units' => 5]);
        AccommodationUnit::create(['accommodation_type_id' => $this->chalet->id, 'name' => 'Chalet 4', 'sort_order' => 4]);

        // 3 guests in 2-person chalets: 2 rooms.
        $party = $this->booking('2026-07-02', '2026-07-04', ['num_adults' => 3]);
        $this->assertSame(2, $party->roomsRequired());
        $this->assertSame([$r3->id, AccommodationUnit::where('name', 'Chalet 4')->value('id')],
            app(\App\Services\RoomAssignmentService::class)->suggest($party));

        $this->actingAs($this->admin)->get(route('admin.bookings.show', $party))->assertOk()
            ->assertSee('this party needs 2 rooms')->assertSee('Suggested')->assertSee('Taken: ' . $taken->booking_ref)->assertSee('Out of use');
    }

    public function test_wrong_rooms_are_refused(): void
    {
        [$c1, $c2] = $this->rooms($this->chalet, 2);
        [$h1] = $this->rooms($this->hostel, 1);
        $c2->update(['is_active' => false]);
        $booking = $this->booking('2026-07-01', '2026-07-03'); // 2 guests: 1 room

        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $booking), ['rooms' => [$h1->id]])->assertSessionHasErrors('rooms');
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $booking), ['rooms' => [$c2->id]])->assertSessionHasErrors('rooms');
        $this->chalet->update(['total_units' => 5]);
        $c3 = AccommodationUnit::create(['accommodation_type_id' => $this->chalet->id, 'name' => 'Chalet 3']);
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $booking), ['rooms' => [$c1->id, $c3->id]])
            ->assertSessionHasErrors('rooms');
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $booking), ['rooms' => [999999]])->assertSessionHasErrors('rooms');

        $this->assertSame(0, $booking->rooms()->count());
    }

    public function test_viewers_cannot_give_rooms_but_staff_can(): void
    {
        [$r1] = $this->rooms($this->chalet, 1);
        $booking = $this->booking('2026-07-01', '2026-07-03');
        $viewer = User::factory()->create(['role' => 'viewer']);
        $viewer->areas()->attach($this->area->id);
        $staff = User::factory()->create(['role' => 'staff']);
        $staff->areas()->attach($this->area->id);

        $this->actingAs($viewer)->put(route('admin.bookings.rooms', $booking), ['rooms' => [$r1->id]])->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.bookings.show', $booking))->assertOk()->assertDontSee('Save rooms');

        $this->actingAs($staff)->put(route('admin.bookings.rooms', $booking), ['rooms' => [$r1->id]])->assertSessionHasNoErrors();
        $this->assertSame(['Chalet 1'], $booking->rooms()->pluck('name')->all());
    }

    public function test_rescheduling_or_cancelling_takes_off_rooms_that_no_longer_fit(): void
    {
        [$r1, $r2] = $this->rooms($this->chalet, 2);
        $a = $this->booking('2026-07-01', '2026-07-03');
        $b = $this->booking('2026-07-10', '2026-07-12');
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $a), ['rooms' => [$r1->id]]);
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $b), ['rooms' => [$r1->id]]);

        // Moving B onto A's dates: Chalet 1 is A's, so B loses it.
        $this->actingAs($this->admin)->patch(route('admin.bookings.reschedule', $b), [
            'accommodation_type_id' => $this->chalet->id, 'check_in_date' => '2026-07-02', 'check_out_date' => '2026-07-04', 'num_adults' => 2,
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'Chalet 1'));
        $this->assertSame([], $b->rooms()->pluck('name')->all());
        $this->assertSame(['Chalet 1'], $a->rooms()->pluck('name')->all());

        // Cancelling A releases its room.
        $this->actingAs($this->admin)->patch(route('admin.bookings.status', $a), ['status' => 'cancelled', 'reason' => 'Guest cancelled']);
        $this->assertSame([], $a->rooms()->pluck('name')->all());
        $this->actingAs($this->admin)->put(route('admin.bookings.rooms', $b), ['rooms' => [$r1->id]])->assertSessionHasNoErrors();
    }

    // ---- payments --------------------------------------------------------

    public function test_payment_status_follows_the_records(): void
    {
        $booking = $this->booking('2026-07-01', '2026-07-03'); // RM 500

        $this->pay($booking, 200)->assertSessionHasNoErrors();
        $this->assertSame('unpaid', $booking->fresh()->payment_status);
        $this->actingAs($this->admin)->get(route('admin.bookings.show', $booking))->assertSee('balance RM 300.00');

        $this->pay($booking, 300);
        $this->assertSame('paid', $booking->fresh()->payment_status);

        $this->pay($booking, 100, 'refund');
        $this->assertSame('refunded', $booking->fresh()->payment_status);

        $this->pay($booking, 500, 'refund')->assertSessionHasErrors('amount');
        $this->assertSame(3, Payment::count());

        $log = ActivityLog::where('action', ActivityLog::ACTION_PAYMENT_RECORDED)->latest('id')->first();
        $this->assertSame('refund', $log->changes['type']);
        $this->assertSame($this->area->id, $log->conservation_area_id);
        $this->assertSame($this->admin->id, Payment::first()->recorded_by);
    }

    public function test_voiding_keeps_the_record_and_updates_the_status(): void
    {
        $booking = $this->booking('2026-07-01', '2026-07-03');
        $this->pay($booking, 500);
        $this->pay($booking, 100, 'refund');
        [$payment, $refund] = Payment::orderBy('id')->get()->all();

        // The payment cannot go while a refund depends on it.
        $this->actingAs($this->admin)->patch(route('admin.bookings.payments.void', [$booking, $payment]), ['void_reason' => 'Typo'])
            ->assertSessionHasErrors('void');

        $this->actingAs($this->admin)->patch(route('admin.bookings.payments.void', [$booking, $refund]), ['void_reason' => 'Entered twice'])
            ->assertSessionHas('success');
        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertNotNull($refund->fresh()->voided_at);
        $this->assertSame('Entered twice', $refund->fresh()->void_reason);

        $this->actingAs($this->admin)->patch(route('admin.bookings.payments.void', [$booking, $payment]), ['void_reason' => 'Wrong booking']);
        $this->assertSame('unpaid', $booking->fresh()->payment_status);
        $this->assertSame(2, Payment::count(), 'voided records stay');

        $this->expectException(\LogicException::class);
        $payment->delete();
    }

    public function test_payments_are_limited_by_permission_and_booking(): void
    {
        $booking = $this->booking('2026-07-01', '2026-07-03');
        $otherBooking = $this->booking('2026-07-05', '2026-07-06');
        $staff = User::factory()->create(['role' => 'staff']);
        $staff->areas()->attach($this->area->id);

        $this->pay($booking, 50, 'payment', $staff)->assertForbidden();
        $this->actingAs($staff)->get(route('admin.bookings.show', $booking))->assertOk()->assertDontSee('Record payment or refund');

        // A payment can only be voided through its own booking.
        $this->pay($booking, 50);
        $payment = Payment::sole();
        $this->actingAs($this->admin)->patch(route('admin.bookings.payments.void', [$otherBooking, $payment]), ['void_reason' => 'x'])->assertNotFound();
        $this->assertNull($payment->fresh()->voided_at);

        // Viewers see the records but cannot add any.
        $viewer = User::factory()->create(['role' => 'viewer']);
        $viewer->areas()->attach($this->area->id);
        $this->pay($booking, 10, 'payment', $viewer)->assertForbidden();
    }

    public function test_existing_paid_and_refunded_bookings_are_backfilled(): void
    {
        $paid = $this->booking('2026-07-01', '2026-07-03', ['payment_status' => 'paid', 'payment_method' => 'cash', 'total_amount' => 420]);
        $refunded = $this->booking('2026-07-05', '2026-07-06', ['payment_status' => 'refunded', 'total_amount' => 300]);
        $this->booking('2026-07-08', '2026-07-09', ['payment_status' => 'unpaid']);

        $migration = require database_path('migrations/2026_12_13_200002_create_payments_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('payments'));
        $migration->up();

        $this->assertSame(3, Payment::count());
        $p = Payment::where('booking_id', $paid->id)->sole();
        $this->assertSame(['payment', '420.00', 'cash'], [$p->type, $p->amount, $p->method]);
        $this->assertSame(['payment', 'refund'], Payment::where('booking_id', $refunded->id)->orderBy('id')->pluck('type')->all());

        // The status worked out from the records matches what was there.
        app(\App\Services\PaymentService::class)->refreshStatus($paid);
        app(\App\Services\PaymentService::class)->refreshStatus($refunded);
        $this->assertSame('paid', $paid->fresh()->payment_status);
        $this->assertSame('refunded', $refunded->fresh()->payment_status);
    }

    public function test_imported_paid_bookings_get_a_payment_record(): void
    {
        $this->chalet->update(['name' => 'Chalet']);
        $csv = "booking_ref,conservation_area,package,accommodation_type,contact_name,contact_email,contact_phone,contact_nationality,booking_type,check_in_date,check_out_date,num_adults,num_children,subtotal,tax,total_amount,status,payment_status,payment_method,special_requests\n"
            . ",AAA,,Chalet,Imported Guest,i@example.com,1,Malaysian,accommodation_only,2026-05-01,2026-05-02,2,0,300,0,300,completed,paid,bank_transfer,\n";

        $this->actingAs($this->admin)->post(route('admin.bookings.import'), [
            'file' => UploadedFile::fake()->createWithContent('import.csv', $csv),
        ])->assertSessionHas('import_result', fn ($r) => $r['imported'] === 1);

        $booking = Booking::where('contact_name', 'Imported Guest')->sole();
        $payment = Payment::where('booking_id', $booking->id)->sole();
        $this->assertSame(['300.00', 'bank_transfer'], [$payment->amount, $payment->method]);
    }
}
