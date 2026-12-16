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
    /** Payment Management: every payment record in the user's areas, and balances due. */
    public function index(Request $request, PaymentService $service)
    {
        $user = $request->user();
        $areas = $this->access()->areas($user, 'payments.view');
        $areaId = $request->integer('area') ?: null;
        if ($areaId && ! $areas->contains('id', $areaId)) {
            abort(403, 'You do not have access to this conservation area.');
        }
        $scope = fn ($q) => $this->access()->scope($q, $user, 'payments.view')->when($areaId, fn ($q) => $q->where('conservation_area_id', $areaId));

        $query = $scope(Payment::query())->with(['booking:id,booking_ref,contact_name', 'recordedBy:id,name'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('paid_on', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('paid_on', '<=', $request->date('to')))
            ->when(in_array($request->type, [Payment::TYPE_PAYMENT, Payment::TYPE_REFUND], true), fn ($q) => $q->where('type', $request->type))
            ->when(array_key_exists((string) $request->method, Payment::METHODS), fn ($q) => $q->where('method', $request->method))
            ->when($request->status === 'voided', fn ($q) => $q->whereNotNull('voided_at'), fn ($q) => $q->whereNull('voided_at'))
            ->orderByDesc('paid_on')->orderByDesc('id');

        $totals = (clone $query)->reorder()->selectRaw('type, SUM(amount) as s')->groupBy('type')->pluck('s', 'type');
        $records = $query->paginate(30)->withQueryString();

        // Bookings not cancelled whose received money does not cover the total.
        $due = $scope(Booking::query())->whereIn('status', ['pending', 'confirmed', 'checked_in', 'completed'])->where('total_amount', '>', 0)
            ->where('payment_status', '!=', 'paid')->with('conservationArea:id,short_name')
            ->orderBy('check_in_date')->limit(50)->get()
            ->map(fn (Booking $b) => ['booking' => $b] + $service->summary($b))
            ->filter(fn ($r) => $r['balance'] > 0)->values();

        return view('admin.payments.index', compact('records', 'totals', 'due', 'areas'));
    }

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
