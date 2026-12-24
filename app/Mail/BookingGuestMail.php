<?php

namespace App\Mail;

use App\Models\Booking;
use App\Services\BookingMailer;
use App\Services\PaymentService;
use App\Support\PaymentDetails;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** An email to the guest about their booking: received, confirmed, cancelled, lapsed or changed. */
class BookingGuestMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Website colours: resources/views/vendor/mail/html/themes/brand.blade.php */
    public $theme = 'brand';

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Booking $booking, public string $kind)
    {
    }

    public function envelope(): Envelope
    {
        $area = $this->booking->conservationArea;

        $subject = $this->kind === BookingMailer::RECEIVED && $this->booking->awaitingPayment()
            ? BookingMailer::SUBJECT_PAYMENT_PENDING
            : BookingMailer::SUBJECTS[$this->kind];

        return new Envelope(
            from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'),
            subject: $subject . ' – ' . $this->booking->booking_ref,
            replyTo: $area?->contact_email ? [new Address($area->contact_email, $area->name)] : [],
        );
    }

    public function content(): Content
    {
        $b = $this->booking->loadMissing(['conservationArea', 'package', 'accommodationType', 'priceLines', 'quotation']);

        return new Content(markdown: 'mail.booking-guest', with: [
            'b' => $b,
            'kind' => $this->kind,
            'area' => $b->conservationArea,
            'viewUrl' => BookingMailer::viewUrl($b),
            'money' => app(PaymentService::class)->summary($b),
            'toPay' => $b->awaitingPayment(),
            'qrUrl' => PaymentDetails::qrUrl(),
            'uploadUrl' => route('booking.payment', ['ref' => $b->booking_ref]),
        ]);
    }
}
