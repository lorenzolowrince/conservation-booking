<?php

namespace App\Services;

use App\Mail\BookingGuestMail;
use App\Mail\NewBookingAlertMail;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * Booking emails (docs/booking-emails.md). Sending never stops the booking
 * action that triggered it: the email is sent straight away, and if the mail
 * server cannot be reached it is put on the queue and retried by the
 * scheduler. Each email sent or failed is recorded on the booking's timeline.
 */
class BookingMailer
{
    public const RECEIVED = 'received';
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';
    public const LAPSED = 'lapsed';
    public const CHANGED = 'changed';

    /** Subject of the "received" email when the guest is asked to pay. */
    public const SUBJECT_PAYMENT_PENDING = 'Booking received – payment pending';

    public const SUBJECTS = [
        self::RECEIVED => 'We have received your booking request',
        self::CONFIRMED => 'Your booking is confirmed',
        self::CANCELLED => 'Your booking has been cancelled',
        self::LAPSED => 'Your booking request has lapsed',
        self::CHANGED => 'Your booking has been changed',
    ];

    public function received(Booking $booking): void
    {
        $this->guest($booking, self::RECEIVED);
    }

    /** After a status change made by staff. Only confirmed and cancelled are emailed. */
    public function statusChanged(Booking $booking, string $from): void
    {
        if ($booking->status === $from) {
            return;
        }
        match ($booking->status) {
            'confirmed' => $this->guest($booking, self::CONFIRMED),
            'cancelled' => $this->guest($booking, self::CANCELLED),
            default => null,
        };
    }

    public function lapsed(Booking $booking): void
    {
        $this->guest($booking, self::LAPSED);
    }

    public function changed(Booking $booking): void
    {
        $this->guest($booking, self::CHANGED);
    }

    /** Tell the area's administrators about a booking made on the public website. */
    public function alertStaff(Booking $booking): void
    {
        if (! config('booking.emails')) {
            return;
        }
        $access = app(AccessControl::class);
        $recipients = User::where('is_active', true)->whereNotNull('email')
            ->whereIn('role', [User::ROLE_SUPER_ADMIN, 'admin'])->get()
            ->filter(fn (User $u) => $access->allows($u, 'bookings.approve', $booking->conservation_area_id))
            ->pluck('email')->map(fn ($e) => strtolower($e))->unique()->values();

        // One email per staff member, so an address the mail server rejects
        // cannot stop the alert reaching everyone else.
        foreach ($recipients as $address) {
            $this->deliver($booking, new NewBookingAlertMail($booking), [$address], "New booking alert to {$address}");
        }
    }

    /** A link that opens the booking's confirmation page without signing in. */
    public static function viewUrl(Booking $booking): string
    {
        return URL::temporarySignedRoute('booking.confirmation', now()->addDays(max(1, (int) config('booking.email_link_days'))), ['ref' => $booking->booking_ref]);
    }

    private function guest(Booking $booking, string $kind): void
    {
        if (! config('booking.emails') || ! filter_var($booking->contact_email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $booking->loadMissing(['conservationArea', 'package', 'accommodationType', 'priceLines']);
        $this->deliver($booking, new BookingGuestMail($booking, $kind), [$booking->contact_email], '"' . self::SUBJECTS[$kind] . '" to the guest');
    }

    private function deliver(Booking $booking, Mailable $mail, array $to, string $what): void
    {
        try {
            Mail::to($to)->send($mail);
            ActivityLog::record(ActivityLog::ACTION_EMAIL_SENT, $booking, "Email sent: {$what}.");
        } catch (\Throwable $e) {
            // A 5xx reply (e.g. "550 No Such User Here") is permanent: retrying
            // would only fail again, so record it for staff to fix the address.
            if ($e instanceof UnexpectedResponseException && $e->getCode() >= 500) {
                Log::warning("Booking email for {$booking->booking_ref} rejected: " . $e->getMessage());
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $booking, "Email could not be sent ({$what}): the mail server rejected the address.");

                return;
            }

            Log::warning("Booking email for {$booking->booking_ref} not sent, queued for retry: " . $e->getMessage());
            try {
                Mail::to($to)->queue($mail);
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $booking, "Email not sent yet ({$what}); it will be retried automatically.");
            } catch (\Throwable $e2) {
                Log::error("Booking email for {$booking->booking_ref} could not be queued: " . $e2->getMessage());
                ActivityLog::record(ActivityLog::ACTION_EMAIL_FAILED, $booking, "Email could not be sent ({$what}).");
            }
        }
    }
}
