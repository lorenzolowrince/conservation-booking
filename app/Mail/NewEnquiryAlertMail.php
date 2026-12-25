<?php

namespace App\Mail;

use App\Models\Enquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the team about an enquiry sent from the website. Replies go to the visitor. */
class NewEnquiryAlertMail extends Mailable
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
        $e = $this->enquiry;

        return new Envelope(
            from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'),
            subject: "New enquiry {$e->reference}: {$e->type_label}",
            replyTo: [new Address($e->email, $e->name)],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.enquiry-alert', with: ['e' => $this->enquiry]);
    }
}
