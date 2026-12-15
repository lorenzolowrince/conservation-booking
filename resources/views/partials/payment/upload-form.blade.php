{{--
    Proof-of-payment upload form (posts to booking.payment.upload). Used by the
    Upload Payment Receipt page and Track Booking.
    $booking        the booking
    $changeLink     show "Not this booking?" (default true)
--}}
@php($maxMb = (int) round(config('payment.receipt_max_kb', 5120) / 1024))
<form method="POST" action="{{ route('booking.payment.upload') }}" enctype="multipart/form-data"
      x-data="{ name: '', tooBig: false, sending: false, max: {{ (int) config('payment.receipt_max_kb', 5120) * 1024 }},
                pick(e) { const f = e.target.files[0]; this.name = f ? f.name : ''; this.tooBig = !!f && f.size > this.max } }"
      @submit="if (tooBig) { $event.preventDefault() } else { sending = true }">
    @csrf
    <div class="mb-4">
        <label for="up-ref" class="form-label">Booking reference</label>
        <div class="flex items-center gap-3">
            <input id="up-ref" type="text" name="ref" value="{{ $booking->booking_ref }}" readonly
                   class="form-input py-3 font-mono uppercase tracking-wide bg-gray-50 flex-1">
            @if($changeLink ?? true)
            <a href="{{ route('booking.payment') }}" class="text-sm text-forest-700 underline shrink-0">Not this booking?</a>
            @endif
        </div>
        @error('ref')<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>

    <label for="up-file" class="form-label">Proof of payment</label>
    <label for="up-file" class="flex flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-8 text-center cursor-pointer transition-colors
                  {{ $errors->has('receipt') ? 'border-red-300 bg-red-50/40' : 'border-gray-300 hover:border-forest-400 hover:bg-forest-50/40' }}">
        <x-icon name="upload" class="w-8 h-8 text-forest-700" />
        <span class="font-medium text-gray-900" x-text="name || 'Choose a file'">Choose a file</span>
        <span class="text-xs text-gray-500">JPG, PNG or PDF, up to {{ $maxMb }} MB. A screenshot of your banking app is fine.</span>
    </label>
    <input id="up-file" type="file" name="receipt" required class="sr-only" @change="pick($event)"
           accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
           @error('receipt') aria-invalid="true" aria-describedby="up-file-error" @enderror>
    <p x-show="tooBig" x-cloak class="form-error" role="alert">This file is larger than {{ $maxMb }} MB. Please choose a smaller file.</p>
    @error('receipt')<p id="up-file-error" class="form-error" role="alert">{{ $message }}</p>@enderror

    <button type="submit" class="btn-earth w-full justify-center py-3.5 mt-5 text-base" :disabled="sending" :class="sending && 'opacity-70'">
        <x-icon name="upload" class="w-5 h-5" /> <span x-text="sending ? 'Uploading…' : 'Upload receipt'">Upload receipt</span>
    </button>
</form>
