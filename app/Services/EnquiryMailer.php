<?php

namespace App\Services;

use App\Mail\EnquiryReceivedMail;
use App\Mail\NewEnquiryAlertMail;
use App\Models\ActivityLog;
use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * Enquiry emails (docs/enquiries.md): an acknowledgement to the visitor and an
 * alert to the team. Like the booking emails, a mail server that cannot be
 * reached never loses the enquiry: the email is queued and retried, and each
 * email sent or failed is recorded in the audit log against the enquiry.
 * BOOKING_EMAILS=false turns these off too.
 */
class EnquiryMailer
{
    public function received(Enquiry $enquiry): void
    {
        if (! config('booking.emails')) {
            return;
        }

        $this->deliver($enquiry, new EnquiryReceivedMail($enquiry), [$enquiry->email], 'acknowledgement to the visitor');

        // One email per team member, so an address the mail server rejects
        // cannot stop the alert reaching everyone else.
        foreach ($this->teamRecipients() as $address) {
            $this->deliver($enquiry, new NewEnquiryAlertMail($enquiry), [$address], "new enquiry alert to {$address}");
        }
    }

    /**
     * Active Super Admins and Administrators who may handle enquiries, plus the
     * addresses in ENQUIRY_NOTIFY_EMAIL.
     *
     * @return Collection<int, string>
     */
    public function teamRecipients(): Collection
    {
        $access = app(AccessControl::class);

        return User::where('is_active', true)->whereNotNull('email')
            ->whereIn('role', [User::ROLE_SUPER_ADMIN, 'admin'])->get()
            ->filter(fn (User $u) => $access->allows($u, 'enquiries.edit'))
            ->pluck('email')
            ->concat(config('site.enquiry_notify', []))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->map(fn ($e) => strtolower($e))
            ->unique()->values();
    }

    private function deliver(Enquiry $enquiry, Mailable $mail, array $to, string $what): void
    {
        try {
            Mail::to($to)->send($mail);
            ActivityLog::record(ActivityLog::ACTION_EMAIL_SENT, $enquiry, "Email sent: {$what} ({$enquiry->reference}).");
        } catch (\Throwable $e) {
            // A 5xx reply (e.g. "550 No Such User Here") is permanent: retrying
            // would only fail again, so record it for staff to fix the address.
            if ($e instanceof UnexpectedResponseException && $e->getCode() >= 500) {
                Log::warning("Enquiry email for {$enquiry->reference} rejected: ".$e->getMessage());
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $enquiry, "Email could not be sent ({$what}, {$enquiry->reference}): the mail server rejected the address.");

                return;
            }

            Log::warning("Enquiry email for {$enquiry->reference} not sent, queued for retry: ".$e->getMessage());
            try {
                Mail::to($to)->queue($mail);
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $enquiry, "Email not sent yet ({$what}, {$enquiry->reference}); it will be retried automatically.");
            } catch (\Throwable $e2) {
                Log::error("Enquiry email for {$enquiry->reference} could not be queued: ".$e2->getMessage());
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $enquiry, "Email could not be sent ({$what}, {$enquiry->reference}).");
            }
        }
    }
}
