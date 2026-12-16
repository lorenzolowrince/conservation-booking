<?php

namespace Tests\Feature;

use App\Mail\BookingGuestMail;
use App\Models\AccommodationType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\ConservationArea;
use App\Models\Payment;
use App\Models\User;
use App\Services\BookingMailer;
use App\Services\ReceiptStore;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Manual payment: bank transfer / DuitNow QR, receipt upload, staff confirmation (docs/rooms-and-payments.md). */
class PaymentReceiptTest extends TestCase
{
    use RefreshDatabase;

    private ConservationArea $area;

    private AccommodationType $acc;

    protected function setUp(): void
    {
        parent::setUp();
        config(['booking.accommodation_only' => true]); // these tests book rooms directly (switched off by default)
        Storage::fake(ReceiptStore::DISK);
        config([
            'payment.bank_name' => 'Test Bank Berhad',
            'payment.account_name' => 'Borneo Refugia Adventure Sdn Bhd',
            'payment.account_number' => '1234 5678 9012',
            'payment.qr_image' => 'images/brand/borneo-refugia-mark.png',
            'payment.qr_payee' => 'BORNEO REFUGIA ADVENTURE',
            'payment.whatsapp' => '012-345 6789',
        ]);
        $this->area = ConservationArea::factory()->create(['code' => 'DVCA']);
        $this->acc = AccommodationType::factory()->create([
            'conservation_area_id' => $this->area->id, 'total_units' => 5, 'capacity' => 4, 'is_active' => true,
        ]);
    }

    private function booking(array $attrs = []): Booking
    {
        return Booking::factory()->create($attrs + [
            'booking_ref' => Booking::generateRef('DVCA'),
            'conservation_area_id' => $this->area->id,
            'accommodation_type_id' => $this->acc->id,
            'booking_type' => 'accommodation_only',
            'contact_name' => 'Jane Mary Tan',
            'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789',
            'total_amount' => 1234,
            'check_in_date' => now()->addDays(40)->toDateString(),
            'check_out_date' => now()->addDays(42)->toDateString(),
        ]);
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create(['role' => $role, 'is_active' => true]);
        $u->areas()->attach($this->area->id);

        return $u;
    }

    private function jpg(string $name = 'receipt.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 40, 40);
    }

    private function png(string $name = 'receipt.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 40, 40);
    }

    private function pdf(string $name = 'receipt.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    private function upload(string $ref, UploadedFile $file)
    {
        return $this->post(route('booking.payment.upload'), ['ref' => $ref, 'receipt' => $file]);
    }

    public function test_a_new_booking_shows_how_to_pay_and_emails_it(): void
    {
        Mail::fake();
        $this->post(route('booking.store'), [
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
        ])->assertRedirect();

        $booking = Booking::sole();
        $this->assertMatchesRegularExpression('/^DVCA\d{8}[0-9A-F]{6}$/', $booking->booking_ref);
        $this->assertGreaterThan(0, $booking->payableAmount(), 'The test booking needs a price.');
        $amount = Money::rm($booking->payableAmount());

        $this->get(route('booking.confirmation', $booking->booking_ref))->assertOk()
            ->assertSee($booking->booking_ref)
            ->assertSee('transfer description', false)
            ->assertSee($amount)
            ->assertSee('Test Bank Berhad')->assertSee('1234 5678 9012')
            ->assertSee('Accepted by all participating banks and e-wallets in Malaysia')
            ->assertSee(route('booking.payment', ['ref' => $booking->booking_ref]), false)
            ->assertSee('https://wa.me/60123456789?text=' . rawurlencode("Hi, I have paid for my booking. My reference number is {$booking->booking_ref}."), false);

        Mail::assertSent(BookingGuestMail::class, function (BookingGuestMail $m) use ($booking, $amount) {
            if ($m->kind !== BookingMailer::RECEIVED || ! $m->hasTo('jane@example.com')) {
                return false;
            }
            $html = $m->render();
            $this->assertStringContainsString(BookingMailer::SUBJECT_PAYMENT_PENDING, $m->envelope()->subject);
            $this->assertStringContainsString($amount, $html);
            $this->assertStringContainsString('1234 5678 9012', $html);
            $this->assertStringContainsString($booking->booking_ref, $html);
            $this->assertStringContainsString('borneo-refugia-mark.png', $html); // the QR image
            $this->assertStringContainsString(e(route('booking.payment', ['ref' => $booking->booking_ref])), $html);

            return true;
        });
    }

    public function test_track_booking_shows_how_to_pay_then_the_upload_form(): void
    {
        $b = $this->booking();

        $this->get(route('booking.track', ['ref' => $b->booking_ref, 'email' => 'jane@example.com']))->assertOk()
            ->assertSeeInOrder(['Step 1 ·', 'Make your payment', 'Test Bank Berhad', '1234 5678 9012', 'DuitNow QR', 'Step 2 ·', 'Upload your receipt', 'Proof of payment'], false)
            ->assertSee(route('booking.payment.upload'), false)
            ->assertSee('DuitNow Cross Border QR')->assertSee('UnionPay, Alipay+, WeChat Pay')
            ->assertDontSee('Not this booking?');

        // Pay first on the upload page too.
        $this->get(route('booking.payment', ['ref' => $b->booking_ref]))->assertOk()
            ->assertSeeInOrder(['Make your payment', 'Test Bank Berhad', 'Upload your receipt', 'Proof of payment'], false);

        // Once a receipt is in, Track shows that instead of the payment details.
        $b->update(['receipt_file' => 'receipts/x.jpg', 'receipt_uploaded_at' => now()]);
        $this->get(route('booking.track', ['ref' => $b->booking_ref, 'email' => 'jane@example.com']))->assertOk()
            ->assertSee('We have your payment receipt')->assertDontSee('Make your payment')->assertSee('Replace receipt');

        // Paid: nothing to pay.
        $b->update(['payment_status' => 'paid']);
        $this->get(route('booking.track', ['ref' => $b->booking_ref, 'email' => 'jane@example.com']))->assertOk()
            ->assertDontSee('Make your payment')->assertDontSee('Proof of payment');
    }

    public function test_a_mail_failure_still_shows_the_thank_you_page(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));
        Mail::shouldReceive('queue', 'send')->andThrow(new \RuntimeException('SMTP down'));

        $response = $this->post(route('booking.store'), [
            'conservation_area_id' => $this->area->id, 'accommodation_type_id' => $this->acc->id,
            'booking_type' => 'accommodation_only', 'contact_name' => 'Jane Tan', 'contact_email' => 'jane@example.com',
            'contact_phone' => '+60123456789', 'contact_nationality' => 'Malaysian',
            'check_in_date' => now()->addDays(31)->toDateString(), 'check_out_date' => now()->addDays(33)->toDateString(),
            'num_adults' => 2, 'num_children' => 0,
        ]);

        $response->assertRedirect(route('booking.confirmation', Booking::sole()->booking_ref));
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_EMAIL_FAILED)->exists());
    }

    public function test_the_upload_page_shows_the_booking_without_contact_details(): void
    {
        $b = $this->booking();

        $this->get(route('booking.payment', ['ref' => strtolower($b->booking_ref)]))->assertOk()
            ->assertSee('Jane T.')->assertDontSee('Jane Mary Tan')
            ->assertDontSee('jane@example.com')->assertDontSee('+60123456789')
            ->assertSee($this->acc->name)->assertSee('RM 1,234.00')->assertSee('Pending')
            ->assertSee('Upload receipt')->assertSee('Test Bank Berhad');

        $this->get(route('booking.payment', ['ref' => 'NOPE20300101ABCDEF']))->assertOk()
            ->assertSee('We could not find a booking with this reference');
    }

    public function test_valid_receipts_are_accepted_renamed_and_a_new_one_replaces_the_old(): void
    {
        $b = $this->booking();

        foreach (['jpg' => $this->jpg(), 'png' => UploadedFile::fake()->image('shot.png', 30, 30), 'pdf' => $this->pdf()] as $ext => $file) {
            $before = $b->fresh()->receipt_file;
            $this->travel(2)->seconds();
            $this->upload($b->booking_ref, $file)->assertRedirect(route('booking.payment.received'));
            $this->followRedirects($this->get(route('booking.payment.received')));

            $now = $b->fresh();
            $this->assertMatchesRegularExpression('/^' . $b->booking_ref . '_\d{14}\.' . $ext . '$/', $now->receipt_file);
            Storage::disk(ReceiptStore::DISK)->assertExists('receipts/' . $now->receipt_file);
            if ($before) {
                Storage::disk(ReceiptStore::DISK)->assertMissing('receipts/' . $before); // replaced, old file deleted
            }
        }

        $this->assertCount(1, Storage::disk(ReceiptStore::DISK)->files('receipts'));
        $this->assertSame(3, ActivityLog::where('action', ActivityLog::ACTION_RECEIPT_UPLOADED)->count());
        $this->assertStringContainsString('replaced', ActivityLog::where('action', ActivityLog::ACTION_RECEIPT_UPLOADED)->latest('id')->first()->description);

        // The page now warns that a new upload replaces the receipt.
        $this->get(route('booking.payment', ['ref' => $b->booking_ref]))->assertSee('will <strong>replace</strong> it', false);
    }

    public function test_the_success_page_says_the_receipt_was_received(): void
    {
        $b = $this->booking();
        $this->followingRedirects()->post(route('booking.payment.upload'), ['ref' => $b->booking_ref, 'receipt' => $this->jpg()])
            ->assertOk()->assertSee('Your payment proof has been received. We will check it and confirm shortly.')->assertSee($b->booking_ref);
    }

    public function test_bad_files_and_references_are_refused(): void
    {
        $b = $this->booking();
        $cancelled = $this->booking(['status' => 'cancelled', 'cancelled_at' => now()]);

        // A program renamed to .jpg, a text file renamed to .pdf, a file over 5 MB.
        $this->upload($b->booking_ref, UploadedFile::fake()->createWithContent('photo.jpg', "MZ\x90\x00\x03\x00\x00\x00" . str_repeat("\x00", 200)))->assertSessionHasErrors('receipt');
        $this->upload($b->booking_ref, UploadedFile::fake()->createWithContent('receipt.pdf', 'just some text, not a PDF'))->assertSessionHasErrors('receipt');
        $this->upload($b->booking_ref, UploadedFile::fake()->create('big.pdf', 5121, 'application/pdf'))->assertSessionHasErrors('receipt');
        // A JPEG that claims to be one but is an HTML page.
        $this->upload($b->booking_ref, UploadedFile::fake()->createWithContent('x.png', '<html><script>alert(1)</script></html>'))->assertSessionHasErrors('receipt');

        $this->upload('NOPE20300101ABCDEF', $this->jpg())->assertSessionHasErrors('ref');
        $this->upload($cancelled->booking_ref, $this->jpg())->assertSessionHasErrors('ref');

        $this->assertNull($b->fresh()->receipt_file);
        $this->assertNull($cancelled->fresh()->receipt_file);
        $this->assertSame([], Storage::disk(ReceiptStore::DISK)->allFiles());

        $this->get(route('booking.payment', ['ref' => $cancelled->booking_ref]))->assertSee('This booking has been cancelled');
    }

    public function test_a_paid_and_confirmed_booking_needs_no_upload(): void
    {
        $b = $this->booking(['status' => 'confirmed', 'payment_status' => 'paid', 'confirmed_at' => now()]);

        $this->get(route('booking.payment', ['ref' => $b->booking_ref]))->assertOk()
            ->assertSee('Your payment is already confirmed')->assertDontSee('name="receipt"', false);
        $this->upload($b->booking_ref, $this->jpg())->assertRedirect(route('booking.payment', ['ref' => $b->booking_ref]));
        $this->assertNull($b->fresh()->receipt_file);
    }

    public function test_receipts_are_never_public(): void
    {
        $b = $this->booking();
        $this->upload($b->booking_ref, $this->jpg());
        $file = $b->fresh()->receipt_file;
        $url = route('admin.bookings.receipt', $b);

        $this->get($url)->assertRedirect(route('login'));
        // Laravel's private-file route needs a signature; nothing else serves the folder.
        $this->assertContains($this->get('/storage/receipts/' . $file)->status(), [403, 404]);
        $this->get('/receipts/' . $file)->assertNotFound();
        $this->assertContains($this->get('/storage/app/private/receipts/' . $file)->status(), [403, 404]);

        $customer = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($customer)->get($url)->assertForbidden();

        // Read-only staff of the area may look at it.
        $this->actingAs($this->staff('viewer'))->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_admin_list_shows_the_receipt_to_check(): void
    {
        $admin = $this->staff('admin');
        $withReceipt = $this->booking();
        $this->upload($withReceipt->booking_ref, $this->jpg());
        $plain = $this->booking(['contact_name' => 'Other Guest']);

        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertOk()
            ->assertSee('1 pending with receipt uploaded')
            ->assertSee('Proof of payment received, waiting for confirmation.')
            ->assertSee('1 with receipt — to confirm')
            ->assertSee('Pending + receipt uploaded')
            ->assertSee('Receipt uploaded, to check')
            ->assertSee('Free capacity, night of');

        // The page's tags stay balanced (an unclosed tile grid swallowed the filters and the table once).
        $html = $this->actingAs($admin)->get(route('admin.bookings.index'))->getContent();
        $main = substr($html, strpos($html, '<main'), strrpos($html, '</main>') - strpos($html, '<main'));
        $this->assertSame(preg_match_all('/<div\b/', $main), substr_count($main, '</div>'), 'Unbalanced <div> tags on the bookings list.');

        $this->actingAs($admin)->get(route('admin.bookings.index', ['status' => 'pending_receipt']))->assertOk()
            ->assertSee($withReceipt->booking_ref)->assertDontSee($plain->booking_ref);

        $this->actingAs($admin)->get(route('admin.bookings.show', $withReceipt))->assertOk()
            ->assertSee('Payment Receipt')->assertSee($withReceipt->fresh()->receipt_file)->assertSee('View receipt')
            ->assertSee('Confirm payment of RM 1,234.00');
        $this->actingAs($admin)->get(route('admin.bookings.show', $plain))->assertSee('No receipt uploaded yet.');
    }

    public function test_confirming_a_payment_records_it_emails_once_and_is_audited(): void
    {
        Mail::fake();
        $admin = $this->staff('admin');
        $b = $this->booking();
        $this->upload($b->booking_ref, $this->jpg());

        $this->actingAs($admin)->post(route('admin.bookings.confirm-payment', $b), ['method' => 'bank_transfer'])->assertSessionHas('success');

        $b->refresh();
        $this->assertSame('confirmed', $b->status);
        $this->assertSame('paid', $b->payment_status);
        $this->assertNotNull($b->receipt_checked_at);
        $payment = Payment::sole();
        $this->assertSame('1234.00', $payment->amount);
        $this->assertSame($b->booking_ref, $payment->reference);
        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->kind === BookingMailer::CONFIRMED);

        // Again (a double click, or a second admin): nothing more happens.
        $this->actingAs($admin)->post(route('admin.bookings.confirm-payment', $b), ['method' => 'bank_transfer']);
        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'confirmed', 'record_payment' => 1]);
        Mail::assertSent(BookingGuestMail::class, 1);
        $this->assertSame(1, Payment::count());

        $change = ActivityLog::where('action', ActivityLog::ACTION_BOOKING_STATUS_CHANGED)->sole();
        $this->assertSame(['from' => 'pending', 'to' => 'confirmed'], array_intersect_key($change->changes, ['from' => 1, 'to' => 1]));
        $this->assertSame($admin->id, $change->user_id);
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_PAYMENT_CONFIRMED)->exists());
        $this->assertTrue(ActivityLog::where('action', ActivityLog::ACTION_PAYMENT_RECORDED)->exists());

        // The receipt is off the to-do list.
        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertDontSee('pending with receipt uploaded');
    }

    public function test_the_status_buttons_confirm_through_the_same_path(): void
    {
        Mail::fake();
        $admin = $this->staff('admin');
        $b = $this->booking();

        // Confirmed without recording a payment (e.g. pay on arrival).
        $this->actingAs($admin)->patch(route('admin.bookings.status', $b), ['status' => 'confirmed', 'record_payment' => 0]);
        $this->assertSame('confirmed', $b->fresh()->status);
        $this->assertSame(0, Payment::count());
        Mail::assertSent(BookingGuestMail::class, fn ($m) => $m->kind === BookingMailer::CONFIRMED);

        // Confirmed but unpaid: the guest can still upload, and staff confirm the payment later.
        $this->upload($b->booking_ref, $this->jpg())->assertRedirect(route('booking.payment.received'));
        $this->actingAs($admin)->post(route('admin.bookings.confirm-payment', $b), ['method' => 'bank_transfer']);
        $this->assertSame('paid', $b->fresh()->payment_status);
        Mail::assertSent(BookingGuestMail::class, 1); // already confirmed: no second email
    }

    public function test_bulk_confirm_changes_only_pending_bookings(): void
    {
        Mail::fake();
        $admin = $this->staff('admin');
        $pending = $this->booking();
        $cancelled = $this->booking(['status' => 'cancelled', 'cancelled_at' => now()]);
        $confirmed = $this->booking(['status' => 'confirmed', 'confirmed_at' => now()->subDay()]);
        $otherArea = Booking::factory()->create(['booking_ref' => Booking::generateRef('XX')]);

        $this->actingAs($admin)->post(route('admin.bookings.bulk-confirm'), ['ids' => [$pending->id, $cancelled->id, $confirmed->id, $otherArea->id]])
            ->assertSessionHas('success');

        $this->assertSame('confirmed', $pending->fresh()->status);
        $this->assertSame('paid', $pending->fresh()->payment_status);
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertSame('unpaid', $confirmed->fresh()->payment_status);
        $this->assertSame('pending', $otherArea->fresh()->status); // not in the admin's area
        $this->assertSame(1, Payment::count());
        Mail::assertSent(BookingGuestMail::class, 1);

        $log = ActivityLog::where('action', ActivityLog::ACTION_BULK_CONFIRMED)->sole();
        $this->assertSame([$pending->booking_ref], $log->changes['confirmed']);
        $this->assertCount(3, $log->changes['skipped']);
    }

    public function test_read_only_and_booking_staff_cannot_confirm_payments(): void
    {
        $b = $this->booking();
        foreach (['viewer', 'staff'] as $role) {
            $user = $this->staff($role);
            $this->actingAs($user)->post(route('admin.bookings.confirm-payment', $b), ['method' => 'bank_transfer'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.bookings.bulk-confirm'), ['ids' => [$b->id]])->assertForbidden();
            $this->actingAs($user)->post(route('admin.bookings.receipt.store', $b), ['receipt' => $this->jpg()])->assertForbidden();
            $this->actingAs($user)->get(route('admin.bookings.index'))->assertOk()->assertDontSee('bulk-form', false);
        }
        $this->assertSame('pending', $b->fresh()->status);
    }

    public function test_staff_can_replace_and_remove_a_receipt_and_it_is_audited(): void
    {
        $admin = $this->staff('admin');
        $b = $this->booking();

        $this->actingAs($admin)->post(route('admin.bookings.receipt.store', $b), ['receipt' => $this->pdf('from-whatsapp.pdf')])->assertSessionHas('success');
        $first = $b->fresh()->receipt_file;
        $this->assertStringEndsWith('.pdf', $first);
        $this->actingAs($admin)->get(route('admin.bookings.receipt', $b))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($admin)->delete(route('admin.bookings.receipt.destroy', $b), ['reason' => 'Wrong file'])->assertSessionHas('success');
        $this->assertNull($b->fresh()->receipt_file);
        Storage::disk(ReceiptStore::DISK)->assertMissing('receipts/' . $first);

        $removed = ActivityLog::where('action', ActivityLog::ACTION_RECEIPT_REMOVED)->sole();
        $this->assertSame(['from' => $first, 'to' => null], $removed->changes);
        $this->assertSame('Wrong file', $removed->reason);
        $this->assertSame($admin->id, $removed->user_id);
        $this->assertStringContainsString('by staff', ActivityLog::where('action', ActivityLog::ACTION_RECEIPT_UPLOADED)->sole()->description);
    }

    public function test_the_amount_is_the_same_everywhere(): void
    {
        Mail::fake();
        $admin = $this->staff('admin');
        $b = $this->booking(['total_amount' => 2345.5]);
        $this->booking(['total_amount' => 100]); // a second pending booking for the totals
        $rm = 'RM 2,345.50';

        $this->withSession(['booking_refs' => [$b->booking_ref]])->get(route('booking.confirmation', $b->booking_ref))->assertSee($rm);
        $this->get(route('booking.payment', ['ref' => $b->booking_ref]))->assertSee($rm);
        $this->assertStringContainsString($rm, (new BookingGuestMail($b, BookingMailer::RECEIVED))->render());
        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertSee($rm)->assertSee('RM 2,445.50'); // row and the Pending tile
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertSee($rm);

        $csv = $this->actingAs($admin)->get(route('admin.bookings.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($b->booking_ref . ',"Jane Mary Tan"', str_replace('Jane Mary Tan,', '"Jane Mary Tan",', $csv));
        $this->assertStringContainsString(',2345.50,Pending,Unpaid,No,No,', $csv);
    }
}
