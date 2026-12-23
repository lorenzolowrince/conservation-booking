{{-- Proof of payment uploaded by the guest (or by staff), and confirming it. --}}
@php
    $isImage = \App\Services\ReceiptStore::isImage($booking->receipt_file);
    $canConfirmPayment = auth()->user()->can('payments.approve', $booking) && in_array($booking->status, ['pending', 'confirmed'], true);
    $canEditReceipt = auth()->user()->can('payments.edit', $booking);
@endphp
<div id="receipt" class="bg-white rounded-xl border {{ $booking->receiptToCheck() ? 'border-earth-300 ring-2 ring-earth-100' : 'border-gray-200' }} p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h2 class="font-display font-bold text-gray-900 flex items-center gap-2"><x-icon name="receipt" class="w-5 h-5 text-earth-700" /> Payment Receipt</h2>
        @if($booking->receiptToCheck())
        <span class="badge bg-earth-100 text-earth-800">To check</span>
        @elseif($booking->receipt_checked_at)
        <span class="badge bg-green-100 text-green-700">Checked {{ $booking->receipt_checked_at->toMalaysia()->format('d M Y') }}</span>
        @endif
    </div>

    @if($booking->hasReceipt())
    <div class="flex flex-col sm:flex-row gap-5">
        @if($isImage)
        <a href="{{ route('admin.bookings.receipt', $booking) }}" target="_blank" rel="noopener" class="shrink-0 block w-full sm:w-40 rounded-lg ring-1 ring-gray-200 overflow-hidden bg-gray-50 hover:ring-forest-400">
            <img src="{{ route('admin.bookings.receipt', $booking) }}" alt="Payment receipt for {{ $booking->booking_ref }}" class="w-full h-48 sm:h-40 object-contain" loading="lazy">
        </a>
        @endif
        <div class="flex-1 min-w-0 text-sm space-y-1">
            <div class="font-mono text-gray-900 break-all">{{ $booking->receipt_file }}</div>
            <div class="text-gray-500">Uploaded {{ $booking->receipt_uploaded_at?->toMalaysia()->format('d M Y, H:i') }}</div>
            <a href="{{ route('admin.bookings.receipt', $booking) }}" target="_blank" rel="noopener" class="btn-secondary py-1.5 px-3 text-sm mt-2">
                View receipt <x-icon name="arrow-right" class="w-4 h-4" />
            </a>
        </div>
    </div>
    @else
    <p class="text-sm text-gray-500">No receipt uploaded yet.@if($booking->awaitingPayment()) The guest can upload one at <a href="{{ route('booking.payment', ['ref' => $booking->booking_ref]) }}" target="_blank" class="text-forest-700 underline">{{ route('booking.payment') }}</a>.@endif</p>
    @endif

    @if($canConfirmPayment && ($booking->awaitingPayment() || $booking->receiptToCheck()))
    <form action="{{ route('admin.bookings.confirm-payment', $booking) }}" method="POST" class="mt-5 pt-5 border-t border-gray-100 space-y-3"
          onsubmit="return confirm('Confirm the payment for {{ $booking->booking_ref }}? {{ $paymentSummary['balance'] > 0 ? 'RM ' . number_format($paymentSummary['balance'], 2) . ' will be recorded as received' : 'Nothing is due' }}{{ $booking->status === 'pending' ? ' and the booking confirmed' : '' }}.')">
        @csrf
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label class="form-label text-xs" for="cp-method">Paid by</label>
                <select id="cp-method" name="method" class="form-input py-2 text-sm">
                    <option value="bank_transfer">Bank transfer / DuitNow QR</option>
                    <option value="cash">Cash</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <button type="submit" class="btn-primary py-2 px-4 text-sm">
                <x-icon name="check" class="w-4 h-4" /> Confirm payment{{ $paymentSummary['balance'] > 0 ? ' of RM ' . number_format($paymentSummary['balance'], 2) : '' }}
            </button>
        </div>
        @if($booking->status === 'pending')
        <label class="flex items-start gap-2 text-xs text-gray-600">
            <input type="hidden" name="notify_guest" value="0">
            <input type="checkbox" name="notify_guest" value="1" checked class="mt-0.5 rounded border-gray-300 text-forest-700">
            <span>Confirm the booking and email the guest "Your booking is confirmed"</span>
        </label>
        @endif
        <p class="text-xs text-gray-500">Check the amount and the reference on the receipt against your bank statement first. The payment is added to the payment records below.</p>
    </form>
    @endif

    @if($canEditReceipt)
    <details class="mt-5 pt-4 border-t border-gray-100" @if($errors->has('receipt')) open @endif>
        <summary class="text-sm font-medium text-forest-700 cursor-pointer">{{ $booking->hasReceipt() ? 'Replace or remove the receipt' : 'Upload a receipt for the guest' }}</summary>
        <form action="{{ route('admin.bookings.receipt.store', $booking) }}" method="POST" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3">
            @csrf
            <div>
                <label class="form-label text-xs" for="rc-file">Receipt (JPG, PNG or PDF, up to 5 MB)</label>
                <input id="rc-file" type="file" name="receipt" required accept=".jpg,.jpeg,.png,.pdf" class="block text-sm">
                @error('receipt')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn-secondary py-2 px-3 text-sm"><x-icon name="upload" class="w-4 h-4" /> {{ $booking->hasReceipt() ? 'Replace' : 'Upload' }}</button>
        </form>
        <p class="text-xs text-gray-500 mt-2">For example a receipt the guest sent by WhatsApp or email.</p>
        @if($booking->hasReceipt())
        <form action="{{ route('admin.bookings.receipt.destroy', $booking) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-3"
              onsubmit="return confirm('Remove this receipt? The file is deleted.')">
            @csrf @method('DELETE')
            <div class="flex-1 min-w-[12rem]">
                <label class="form-label text-xs" for="rc-reason">Reason (optional)</label>
                <input id="rc-reason" type="text" name="reason" maxlength="500" class="form-input py-2 text-sm" placeholder="e.g. wrong file">
            </div>
            <button type="submit" class="py-2 px-3 text-sm rounded-lg border border-red-200 text-red-700 hover:bg-red-50">Remove receipt</button>
        </form>
        @endif
    </details>
    @endif
</div>
