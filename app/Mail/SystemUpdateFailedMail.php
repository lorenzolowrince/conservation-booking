<?php

namespace App\Mail;

use App\Models\SystemUpdate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to admins when a system update fails. */
class SystemUpdateFailedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public SystemUpdate $update)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'), subject: 'System update failed: booking paused until verified');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.system-update-failed');
    }
}
