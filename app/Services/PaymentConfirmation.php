<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one way a booking becomes Confirmed (docs/rooms-and-payments.md).
 * Staff use it from the booking page (status buttons, "Confirm payment") and
 * from the bulk action on the list; an online payment gateway, if one is
 * added later, would call it too.
 *
 * - With $recordPayment, the balance still due is recorded as a payment in
 *   the booking's payment list and the receipt is marked as checked.
 * - A booking that is not yet Confirmed becomes Confirmed, and the guest is
 *   sent "Your booking is confirmed" once: confirming a booking that is
 *   already Confirmed never sends it again.
 * Whether the booking may be reactivated (cancelled or completed back to
 * confirmed) is checked by the caller first.
 */
class PaymentConfirmation
{
    public function __construct(private PaymentService $payments, private BookingMailer $mailer)
    {
    }

    /**
     * @param  string  $via  who confirmed: 'admin', 'bulk' or a gateway name
     * @return array{status_changed: bool, payment: ?Payment, from: string}
     */
    public function confirm(
        Booking $booking,
        ?User $by,
        bool $recordPayment = true,
        string $method = 'bank_transfer',
        string $via = 'admin',
        bool $notifyGuest = true,
        ?string $note = null,
    ): array {
        $result = DB::transaction(function () use ($booking, $by, $recordPayment, $method, $via, $note) {
            // One confirmation at a time per booking: a double click or two
            // staff at once cannot record the payment or send the email twice.
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $booking->setRawAttributes($locked->getAttributes(), true);
            $from = $booking->status;
            $payment = null;

            if ($recordPayment) {
                $due = $this->payments->summary($booking)['balance'];
                if ($due > 0) {
                    $payment = $this->payments->record($booking, [
                        'type' => Payment::TYPE_PAYMENT,
                        'amount' => $due,
                        'method' => $method,
                        'reference' => $booking->booking_ref,
                        'paid_on' => now()->toDateString(),
                        'notes' => $note ?? ($booking->receipt_file ? 'Receipt checked: ' . $booking->receipt_file : 'Payment confirmed'),
                    ], $by?->id);
                }
                $booking->receipt_checked_at = now();
            }

            $changed = $from !== 'confirmed';
            if ($changed) {
                $booking->status = 'confirmed';
                $booking->confirmed_at = now();
            }
            $booking->save();

            return ['status_changed' => $changed, 'payment' => $payment, 'from' => $from];
        });

        if ($result['status_changed']) {
            ActivityLog::record(ActivityLog::ACTION_BOOKING_STATUS_CHANGED, $booking,
                "Booking {$booking->booking_ref} status changed from {$result['from']} to confirmed"
                . ($recordPayment ? ' (payment checked)' : '') . ($via === 'bulk' ? ' by bulk confirm.' : '.'),
                changes: ['from' => $result['from'], 'to' => 'confirmed', 'via' => $via, 'payment_recorded' => (bool) $result['payment']],
                actor: $by);
        }
        if ($recordPayment) {
            ActivityLog::record(ActivityLog::ACTION_PAYMENT_CONFIRMED, $booking,
                "Payment for {$booking->booking_ref} confirmed"
                . ($result['payment'] ? ' (RM ' . number_format((float) $result['payment']->amount, 2) . ' recorded)' : ' (nothing was due)') . '.',
                changes: ['receipt' => $booking->receipt_file, 'via' => $via, 'payment_id' => $result['payment']?->id,
                    'payment_status' => $booking->payment_status],
                actor: $by);
        }

        if ($result['status_changed'] && $notifyGuest) {
            $this->mailer->statusChanged($booking, $result['from']);
        }

        return $result;
    }
}
