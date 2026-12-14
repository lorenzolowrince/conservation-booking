<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\PaymentConfirmation;
use App\Services\ReceiptStore;
use Illuminate\Http\Request;

/**
 * The guest's proof of payment on a booking: viewing it (anyone who can see
 * the booking), replacing or removing it (payments.edit) and confirming the
 * payment (payments.approve). Receipts are never public: this is the only
 * way to open one.
 */
class BookingReceiptController extends Controller
{
    public function show(Booking $booking, ReceiptStore $store)
    {
        $path = $store->path($booking);
        abort_unless($path, 404, 'This booking has no receipt file.');

        return response()->file($path, [
            'Content-Type' => (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request, Booking $booking, ReceiptStore $store)
    {
        $request->validate(['receipt' => ReceiptStore::rules()], [
            'receipt.max' => 'The file is larger than 5 MB.',
        ]);

        $store->store($booking, $request->file('receipt'), byStaff: true);

        return back()->with('success', 'Receipt saved.');
    }

    public function destroy(Request $request, Booking $booking, ReceiptStore $store)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:500']);

        $store->remove($booking, $data['reason'] ?? null);

        return back()->with('success', 'Receipt removed.');
    }

    /** "Confirm payment": the balance is recorded as received and the booking confirmed. */
    public function confirm(Request $request, Booking $booking, PaymentConfirmation $confirmation)
    {
        $data = $request->validate([
            'method' => 'required|in:bank_transfer,online,cash,other',
            'notify_guest' => 'nullable|boolean',
        ]);

        if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
            return back()->with('error', 'Only a pending or confirmed booking can have its payment confirmed.');
        }

        $result = $confirmation->confirm($booking, $request->user(), true, $data['method'],
            notifyGuest: $request->boolean('notify_guest', true));

        return back()->with('success', 'Payment confirmed'
            . ($result['payment'] ? ': RM ' . number_format((float) $result['payment']->amount, 2) . ' recorded' : '')
            . ($result['status_changed'] ? ', booking confirmed' . ($request->boolean('notify_guest', true) ? ' and the guest emailed' : '') : '') . '.');
    }
}
