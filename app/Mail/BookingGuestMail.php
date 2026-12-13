<?php

namespace App\Mail;

use App\Models\Booking;
use App\Services\BookingMailer;
use App\Services\PaymentService;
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

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Booking $booking, public string $kind)
    {
    }

    public function envelope(): Envelope
    {
        $area = $this->booking->conservationArea;

        return new Envelope(
            subject: BookingMailer::SUBJECTS[$this->kind] . ' – ' . $this->booking->booking_ref,
            replyTo: $area?->contact_email ? [new Address($area->contact_email, $area->name)] : [],
        );
    }

    public function content(): Content
    {
        $b = $this->booking->loadMissing(['conservationArea', 'package', 'accommodationType', 'priceLines']);

        return new Content(markdown: 'mail.booking-guest', with: [
            'b' => $b,
            'kind' => $this->kind,
            'area' => $b->conservationArea,
            'viewUrl' => BookingMailer::viewUrl($b),
            'money' => app(PaymentService::class)->summary($b),
        ]);
    }
}
