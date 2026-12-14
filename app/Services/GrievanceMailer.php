<?php

namespace App\Services;

use App\Mail\GrievanceComplainantMail;
use App\Mail\GrievanceStaffMail;
use App\Models\ActivityLog;
use App\Models\Grievance;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * Complaint emails (docs/grievances.md). Like the booking and enquiry emails,
 * a mail server that cannot be reached never loses or undoes anything: the
 * email is queued and retried, and every attempt (sent, queued, rejected) is
 * recorded in the audit log against the complaint. BOOKING_EMAILS=false turns
 * these off too.
 */
class GrievanceMailer
{
    /** Acknowledgement to the complainant and an alert to the team. */
    public function received(Grievance $grievance): void
    {
        if (! config('booking.emails')) {
            return;
        }

        $this->deliver($grievance, new GrievanceComplainantMail($grievance, GrievanceComplainantMail::RECEIVED), $grievance->email, 'acknowledgement to the complainant');

        foreach ($this->teamRecipients($grievance) as $address) {
            $this->deliver($grievance, new GrievanceStaffMail($grievance, GrievanceStaffMail::NEW), $address, "new complaint alert to {$address}");
        }
    }

    public function assigned(Grievance $grievance, User $officer): void
    {
        if (! config('booking.emails') || ! filter_var($officer->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->deliver($grievance, new GrievanceStaffMail($grievance, GrievanceStaffMail::ASSIGNED), $officer->email, "assignment to {$officer->name}");
    }

    public function statusChanged(Grievance $grievance, ?string $message): void
    {
        if (! config('booking.emails')) {
            return;
        }

        $this->deliver($grievance, new GrievanceComplainantMail($grievance, GrievanceComplainantMail::STATUS, $message), $grievance->email,
            "status update ({$grievance->status_label}) to the complainant");
    }

    public function resolved(Grievance $grievance): void
    {
        if (! config('booking.emails')) {
            return;
        }

        $this->deliver($grievance, new GrievanceComplainantMail($grievance, GrievanceComplainantMail::RESOLVED, $grievance->final_response), $grievance->email,
            'final response to the complainant');
    }

    /**
     * Active Super Admins, and Administrators who can manage this complaint
     * (grievances.approve in its area), plus GRIEVANCE_NOTIFY_EMAIL.
     *
     * @return Collection<int, string>
     */
    public function teamRecipients(Grievance $grievance): Collection
    {
        return User::where('is_active', true)->whereNotNull('email')
            ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])->get()
            ->filter(fn (User $u) => Grievance::userMay($u, 'grievances.approve', $grievance))
            ->pluck('email')
            ->concat(config('site.grievance_notify', []))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->map(fn ($e) => strtolower($e))
            ->unique()->values();
    }

    private function deliver(Grievance $grievance, Mailable $mail, string $to, string $what): void
    {
        $ref = $grievance->reference;
        try {
            Mail::to($to)->send($mail);
            ActivityLog::record(ActivityLog::ACTION_EMAIL_SENT, $grievance, "Email sent: {$what} ({$ref}).");
        } catch (\Throwable $e) {
            // A 5xx reply (e.g. "550 No Such User Here") is permanent: retrying would only fail again.
            if ($e instanceof UnexpectedResponseException && $e->getCode() >= 500) {
                Log::warning("Complaint email for {$ref} rejected: ".$e->getMessage());
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $grievance, "Email could not be sent ({$what}, {$ref}): the mail server rejected the address.");

                return;
            }

            Log::warning("Complaint email for {$ref} not sent, queued for retry: ".$e->getMessage());
            try {
                Mail::to($to)->queue($mail);
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $grievance, "Email not sent yet ({$what}, {$ref}); it will be retried automatically.");
            } catch (\Throwable $e2) {
                Log::error("Complaint email for {$ref} could not be queued: ".$e2->getMessage());
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $grievance, "Email could not be sent ({$what}, {$ref}).");
            }
        }
    }
}
