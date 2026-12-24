<?php

namespace App\Mail;

use App\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Confirms to the visitor that their enquiry arrived. */
class EnquiryReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Website colours: resources/views/vendor/mail/html/themes/brand.blade.php */
    public $theme = 'brand';

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Enquiry $enquiry)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'),
            subject: "We've received your enquiry ({$this->enquiry->reference})",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.enquiry-received', with: ['e' => $this->enquiry]);
    }
}
