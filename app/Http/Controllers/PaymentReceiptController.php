<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\ReceiptStore;
use Illuminate\Http\Request;

/**
 * Public "Upload payment receipt" page (docs/rooms-and-payments.md). The
 * guest gives the booking reference and the file. Only what the guest needs
 * to recognise the booking is shown: the name shortened to "Jane T.", what
 * was booked, the dates, the amount and the status; never contact details.
 */
class PaymentReceiptController extends Controller
{
    public function show(Request $request)
    {
        $ref = $this->normalise($request->query('ref'));
        $booking = $ref !== '' ? $this->find($ref) : null;

        return view('booking.payment', [
            'ref' => $ref,
            'booking' => $booking,
            'notFound' => $ref !== '' && ! $booking,
        ]);
    }

    public function store(Request $request, ReceiptStore $store)
    {
        $request->merge(['ref' => $this->normalise($request->input('ref'))]);
        $request->validate([
            'ref' => 'required|string|max:40',
            'receipt' => ReceiptStore::rules(),
        ], [
            'ref.required' => 'Enter your booking reference.',
            'receipt.required' => 'Choose the receipt file to upload.',
            'receipt.max' => 'The file is larger than 5 MB. Please upload a smaller file (a screenshot or a photo is fine).',
            'receipt.uploaded' => 'The file could not be uploaded. It may be larger than 5 MB.',
        ]);

        $booking = $this->find($request->ref);
        $back = redirect()->route('booking.payment', ['ref' => $request->ref])->withInput();

        if (! $booking) {
            return $back->withErrors(['ref' => 'We could not find a booking with this reference. Please check it against your confirmation email.']);
        }
        if ($booking->status === 'cancelled') {
            return $back->withErrors(['ref' => 'This booking has been cancelled, so no payment can be made for it. Please contact us if you think this is a mistake.']);
        }
        if ($this->alreadyConfirmed($booking)) {
            return redirect()->route('booking.payment', ['ref' => $booking->booking_ref]);
        }

        $store->store($booking, $request->file('receipt'));

        return redirect()->route('booking.payment.received')->with('receipt_received', $booking->booking_ref);
    }

    public function received(Request $request)
    {
        $ref = $request->session()->get('receipt_received');
        if (! $ref) {
            return redirect()->route('booking.payment');
        }

        return view('booking.payment-received', ['ref' => $ref]);
    }

    /** Paid and confirmed: nothing more to upload. */
    public static function alreadyConfirmed(Booking $booking): bool
    {
        return in_array($booking->status, ['confirmed', 'checked_in', 'completed'], true) && $booking->payment_status === 'paid';
    }

    private function find(string $ref): ?Booking
    {
        return Booking::where('booking_ref', $ref)
            ->with(['conservationArea:id,name,short_name', 'package:id,name', 'accommodationType:id,name'])
            ->first();
    }

    private function normalise(mixed $ref): string
    {
        return mb_substr(strtoupper(preg_replace('/\s+/', '', (string) $ref)), 0, 40);
    }
}
