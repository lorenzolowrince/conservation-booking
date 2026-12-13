<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments and refunds on bookings. The booking's payment status follows
 * from the records: paid once the amount received covers the total,
 * refunded once money has been returned and nothing is left paid, otherwise
 * unpaid (a part payment shows as a balance due).
 * paid: received (less refunds) covers the total;
 * refunded: some money was returned and the total is no longer covered;
 * unpaid: otherwise, including part payments (the balance shows what is due).
 */
class PaymentService
{
    /** @return array{paid: float, refunded: float, net: float, total: float, balance: float} */
    public function summary(Booking $booking): array
    {
        $sums = Payment::where('booking_id', $booking->id)->valid()
            ->selectRaw('type, SUM(amount) as s')->groupBy('type')->pluck('s', 'type');
        $paid = round((float) ($sums[Payment::TYPE_PAYMENT] ?? 0), 2);
        $refunded = round((float) ($sums[Payment::TYPE_REFUND] ?? 0), 2);
        $total = round((float) $booking->total_amount, 2);
        $net = round($paid - $refunded, 2);

        return ['paid' => $paid, 'refunded' => $refunded, 'net' => $net, 'total' => $total, 'balance' => round(max(0, $total - $net), 2)];
    }

    public function record(Booking $booking, array $data, ?int $byUserId = null): Payment
    {
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }

        $payment = DB::transaction(function () use ($booking, $data, $amount, $byUserId) {
            // One booking at a time, so two refunds cannot both pass the check.
            Booking::whereKey($booking->id)->lockForUpdate()->first();

            if ($data['type'] === Payment::TYPE_REFUND && $amount > $this->summary($booking)['net']) {
                throw ValidationException::withMessages(['amount' => 'A refund cannot be more than has been paid (RM '
                    . number_format($this->summary($booking)['net'], 2) . ').']);
            }

            $payment = Payment::create([
                'booking_id' => $booking->id,
                'conservation_area_id' => $booking->conservation_area_id,
                'type' => $data['type'],
                'amount' => $amount,
                'method' => $data['method'] ?? null,
                'reference' => $data['reference'] ?? null,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $byUserId,
            ]);
            $this->refreshStatus($booking);

            return $payment;
        });

        ActivityLog::record(ActivityLog::ACTION_PAYMENT_RECORDED, $booking,
            ucfirst($payment->type) . ' of RM ' . number_format($amount, 2) . " recorded for {$booking->booking_ref}"
            . ($payment->method ? ' (' . $payment->methodLabel() . ')' : '') . '.',
            changes: ['payment_id' => $payment->id, 'type' => $payment->type, 'amount' => $amount,
                'method' => $payment->method, 'reference' => $payment->reference, 'paid_on' => $payment->paid_on->toDateString(),
                'payment_status' => $booking->payment_status]);

        return $payment;
    }

    public function void(Payment $payment, string $reason, ?int $byUserId = null): void
    {
        if ($payment->isVoided()) {
            return;
        }
        $booking = $payment->booking;

        DB::transaction(function () use ($payment, $reason, $byUserId, $booking) {
            Booking::whereKey($booking->id)->lockForUpdate()->first();

            // Voiding a payment must not leave more refunded than paid.
            if ($payment->type === Payment::TYPE_PAYMENT && $this->summary($booking)['net'] - (float) $payment->amount < 0) {
                throw ValidationException::withMessages(['void' => 'Void the refund first: removing this payment would leave more refunded than paid.']);
            }

            $payment->forceFill(['voided_at' => now(), 'voided_by' => $byUserId, 'void_reason' => $reason])->save();
            $this->refreshStatus($booking);
        });

        ActivityLog::record(ActivityLog::ACTION_PAYMENT_VOIDED, $booking,
            ucfirst($payment->type) . ' of RM ' . number_format((float) $payment->amount, 2) . " on {$booking->booking_ref} voided.",
            changes: ['payment_id' => $payment->id, 'payment_status' => $booking->payment_status], reason: $reason);
    }

    /** Set the booking's payment status from its records. */
    public function refreshStatus(Booking $booking): void
    {
        $s = $this->summary($booking);

        $status = match (true) {
            // Money has gone back and the booking is no longer fully paid.
            $s['refunded'] > 0 && $s['net'] < $s['total'] => 'refunded',
            $s['total'] > 0 && $s['net'] >= $s['total'] => 'paid',
            default => 'unpaid',
        };

        if ($booking->payment_status !== $status) {
            $booking->payment_status = $status;
            $booking->save();
        }
    }
}
