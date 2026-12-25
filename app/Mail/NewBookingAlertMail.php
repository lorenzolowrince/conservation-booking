<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells an area's administrators that a guest booked on the public website. */
class NewBookingAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Website colours: resources/views/vendor/mail/html/themes/brand.blade.php */
    public $theme = 'brand';

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Booking $booking)
    {
    }

    public function envelope(): Envelope
    {
        $b = $this->booking->loadMissing('conservationArea');

        return new Envelope(
            from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'),
            subject: "New booking {$b->booking_ref}: {$b->conservationArea?->short_name}, {$b->check_in_date->format('d M Y')}",
            replyTo: [new Address($b->contact_email, $b->contact_name)],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.booking-alert', with: [
            'b' => $this->booking->loadMissing(['conservationArea', 'package', 'accommodationType']),
        ]);
    }
}
