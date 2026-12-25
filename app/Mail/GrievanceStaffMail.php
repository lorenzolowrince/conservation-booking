<?php

namespace App\Mail;

use App\Models\Grievance;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells staff about a new complaint, or that one has been assigned to them. */
class GrievanceStaffMail extends Mailable
{
    use Queueable, SerializesModels;

    public const NEW = 'new';
    public const ASSIGNED = 'assigned';

    /** Website colours: resources/views/vendor/mail/html/themes/brand.blade.php */
    public $theme = 'brand';

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Grievance $grievance, public string $kind)
    {
    }

    public function envelope(): Envelope
    {
        $g = $this->grievance;

        return new Envelope(from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'), subject: $this->kind === self::ASSIGNED
            ? "Complaint {$g->reference} assigned to you: {$g->subject}"
            : "New complaint {$g->reference}: {$g->category_label}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.grievance-staff', with: ['g' => $this->grievance, 'kind' => $this->kind]);
    }
}
