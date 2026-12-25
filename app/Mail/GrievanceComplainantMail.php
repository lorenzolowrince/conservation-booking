<?php

namespace App\Mail;

use App\Models\Grievance;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Emails to the person who made a complaint: the acknowledgement, a status
 * update, or the final response. Internal remarks are never included.
 */
class GrievanceComplainantMail extends Mailable
{
    use Queueable, SerializesModels;

    public const RECEIVED = 'received';
    public const STATUS = 'status';
    public const RESOLVED = 'resolved';

    /** Website colours: resources/views/vendor/mail/html/themes/brand.blade.php */
    public $theme = 'brand';

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Grievance $grievance, public string $kind, public ?string $response = null)
    {
    }

    public function envelope(): Envelope
    {
        $ref = $this->grievance->reference;

        return new Envelope(from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'), subject: match ($this->kind) {
            self::RECEIVED => "Complaint received ({$ref})",
            self::RESOLVED => "Resolution of your complaint ({$ref})",
            default => "Update on your complaint ({$ref}): {$this->grievance->status_label}",
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.grievance-complainant', with: ['g' => $this->grievance, 'kind' => $this->kind, 'response' => $this->response]);
    }
}
