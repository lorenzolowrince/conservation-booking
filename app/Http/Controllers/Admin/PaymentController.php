<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;

/** Recording payments and refunds on a booking; mistakes are voided. */
class PaymentController extends Controller
{
    public function store(Request $request, Booking $booking, PaymentService $payments)
    {
        $data = $request->validate([
            'type' => 'required|in:' . Payment::TYPE_PAYMENT . ',' . Payment::TYPE_REFUND,
            'amount' => 'required|numeric|min:0.01|max:9999999',
            'method' => 'required|in:' . implode(',', array_keys(Payment::METHODS)),
            'reference' => 'nullable|string|max:100',
            'paid_on' => 'required|date|before_or_equal:today',
            'notes' => 'nullable|string|max:500',
        ]);

        $payments->record($booking, $data, $request->user()->id);

        return back()->with('success', ($data['type'] === Payment::TYPE_REFUND ? 'Refund' : 'Payment') . ' recorded.');
    }

    public function void(Request $request, Booking $booking, Payment $payment, PaymentService $payments)
    {
        $data = $request->validate(['void_reason' => 'required|string|max:500']);

        $payments->void($payment, $data['void_reason'], $request->user()->id);

        return back()->with('success', ucfirst($payment->type) . ' voided.');
    }
}
