{{--
    How to pay a booking: bank transfer details and the DuitNow QR, from
    config/payment.php (App\Support\PaymentDetails). Used by the booking
    confirmation, Track Booking and receipt upload pages.
    $booking        the booking (reference and amount)
    $showUpload     show the "Upload payment receipt" button (default true)
--}}
@php
    $ref = $booking->booking_ref;
    $amount = $booking->payableAmount();
    $qr = \App\Support\PaymentDetails::qrUrl();
    $wa = \App\Support\PaymentDetails::whatsappUrl("Hi, I have paid for my booking. My reference number is {$ref}.");
@endphp
<div class="panel overflow-hidden" x-data="{ copied: null, qrOpen: false,
        copy(key, text) { navigator.clipboard?.writeText(text).then(() => { this.copied = key; setTimeout(() => this.copied = null, 2000) }) } }"
     @keydown.escape.window="qrOpen = false">
    <div class="px-6 sm:px-7 py-4 border-b border-gray-100 flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="font-sans font-semibold text-gray-900">How to pay</h2>
        <div class="text-sm text-gray-600">Amount to pay <span class="ml-1 text-xl font-bold text-forest-800 tabular-nums">{{ \App\Support\Money::rm($amount) }}</span></div>
    </div>

    <div class="p-6 sm:p-7 space-y-6">
        @if(! \App\Support\PaymentDetails::configured())
        <p class="text-sm text-gray-700 bg-sand-50 ring-1 ring-sand-200 rounded-xl p-4">
            Our team will send you the payment details by email. Please quote your booking reference <strong class="font-mono">{{ $ref }}</strong> when you pay.
        </p>
        @else
        <div class="grid gap-6 {{ \App\Support\PaymentDetails::hasBank() && $qr ? 'sm:grid-cols-[minmax(0,1fr)_12rem]' : '' }}">
            @if(\App\Support\PaymentDetails::hasBank())
            <div>
                <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-900 mb-3"><x-icon name="bank" class="w-5 h-5 text-forest-700" /> Bank transfer</h3>
                <dl class="divide-y divide-gray-100 rounded-xl ring-1 ring-gray-200 text-sm">
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">Bank</dt><dd class="font-medium text-gray-900 text-right">{{ \App\Support\PaymentDetails::bankName() }}</dd>
                    </div>
                    @if(\App\Support\PaymentDetails::accountName())
                    <div class="flex justify-between gap-4 px-4 py-3">
                        <dt class="text-gray-500">Account name</dt><dd class="font-medium text-gray-900 text-right">{{ \App\Support\PaymentDetails::accountName() }}</dd>
                    </div>
                    @endif
                    <div class="flex items-center justify-between gap-3 px-4 py-3">
                        <dt class="text-gray-500">Account number</dt>
                        <dd class="flex items-center gap-2">
                            <span class="font-mono font-semibold text-gray-900 tracking-wide whitespace-nowrap">{{ \App\Support\PaymentDetails::accountNumber() }}</span>
                            <button type="button" @click="copy('acc', @js(preg_replace('/\s+/', '', \App\Support\PaymentDetails::accountNumber())))"
                                    class="btn-secondary py-1 px-2.5 text-xs" aria-label="Copy account number">
                                <x-icon name="copy" class="w-3.5 h-3.5" x-show="copied !== 'acc'" />
                                <x-icon name="check" class="w-3.5 h-3.5" x-show="copied === 'acc'" x-cloak />
                                <span x-text="copied === 'acc' ? 'Copied' : 'Copy'">Copy</span>
                            </button>
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 px-4 py-3 bg-forest-50/60">
                        <dt class="text-gray-700 font-medium">Transfer description</dt>
                        <dd class="flex items-center gap-2">
                            <span class="font-mono font-semibold text-forest-900 tracking-wide whitespace-nowrap">{{ $ref }}</span>
                            <button type="button" @click="copy('ref', @js($ref))" class="btn-secondary py-1 px-2.5 text-xs" aria-label="Copy booking reference">
                                <x-icon name="copy" class="w-3.5 h-3.5" x-show="copied !== 'ref'" />
                                <x-icon name="check" class="w-3.5 h-3.5" x-show="copied === 'ref'" x-cloak />
                                <span x-text="copied === 'ref' ? 'Copied' : 'Copy'">Copy</span>
                            </button>
                        </dd>
                    </div>
                </dl>
                <p class="form-hint mt-2">Put your booking reference in the transfer description (recipient reference), so we can match your payment.</p>
            </div>
            @endif

            @if($qr)
            <div class="text-center min-w-0">
                <h3 class="text-sm font-semibold text-gray-900 mb-3 sm:text-left">DuitNow QR</h3>
                <button type="button" @click="qrOpen = true" class="group block mx-auto rounded-xl ring-1 ring-gray-200 p-2 bg-white hover:ring-forest-400 focus-visible:ring-forest-600"
                        aria-label="Enlarge the DuitNow QR code">
                    <img src="{{ $qr }}" alt="DuitNow QR code{{ \App\Support\PaymentDetails::qrPayee() ? ' for ' . \App\Support\PaymentDetails::qrPayee() : '' }}" class="w-44 h-44 object-contain" loading="lazy">
                    <span class="block text-xs text-forest-700 mt-1 group-hover:underline">Tap to enlarge</span>
                </button>
                @if(\App\Support\PaymentDetails::qrPayee())
                <div class="mt-2 text-sm font-medium text-gray-900 break-words">{{ \App\Support\PaymentDetails::qrPayee() }}</div>
                @endif
                <p class="text-xs text-gray-500 mt-1">Accepted by all participating banks and e-wallets in Malaysia{{ config('payment.cross_border') ? ', and by selected overseas apps (see below)' : '' }}</p>
            </div>

            {{-- Full-screen QR: Esc or a click closes it --}}
            <template x-teleport="body">
                <div x-show="qrOpen" x-cloak x-transition.opacity @click="qrOpen = false" role="dialog" aria-modal="true" aria-label="DuitNow QR code"
                     class="fixed inset-0 z-[100] bg-black/85 flex flex-col items-center justify-center p-4 cursor-zoom-out">
                    <img src="{{ $qr }}" alt="DuitNow QR code" class="max-w-full max-h-[80vh] w-auto bg-white rounded-2xl p-3 sm:p-5">
                    <p class="text-white/85 text-sm mt-4 text-center">{{ \App\Support\PaymentDetails::qrPayee() }} · Reference {{ $ref }}<br><span class="text-white/60">Press Esc or tap anywhere to close</span></p>
                </div>
            </template>
            @endif
        </div>

        @if($qr && config('payment.cross_border'))
        {{-- DuitNow Cross Border QR: tourists can pay the same QR from these apps --}}
        <details open class="group rounded-xl ring-1 ring-gray-200 bg-gray-50/60 text-sm">
            <summary class="flex items-center justify-between gap-3 px-4 py-3 cursor-pointer list-none font-medium text-gray-900 [&::-webkit-details-marker]:hidden">
                <span class="flex items-center gap-2"><x-icon name="globe" class="w-5 h-5 text-forest-700" /> Paying from overseas? DuitNow Cross Border QR</span>
                <x-icon name="chevron-down" class="w-4 h-4 text-gray-500 transition-transform group-open:rotate-180" />
            </summary>
            <div class="px-4 pb-4">
                <p class="text-gray-600">International visitors can scan the same DuitNow QR code instantly and securely with these banking and e-wallet apps:</p>
                <table class="w-full mt-3 text-left rounded-lg overflow-hidden ring-1 ring-gray-200 bg-white">
                    <thead class="bg-forest-900 text-white text-xs uppercase tracking-wide">
                        <tr><th scope="col" class="px-3 py-2 font-semibold w-28">Country</th><th scope="col" class="px-3 py-2 font-semibold">Banks / e-wallets</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach(config('payment.cross_border') as $country => $apps)
                        <tr class="align-top"><th scope="row" class="px-3 py-2 font-medium text-gray-900">{{ $country }}</th><td class="px-3 py-2 text-gray-700">{{ $apps }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="text-xs text-gray-500 mt-2">From another country, or not sure? Pay by bank transfer above, or contact us.</p>
            </div>
        </details>
        @endif
        @endif

        @if(($showUpload ?? true) || $wa)
        <div class="flex flex-col sm:flex-row gap-3 pt-1">
            @if($showUpload ?? true)
            <a href="{{ route('booking.payment', ['ref' => $ref]) }}" class="btn-earth justify-center py-3.5 px-6 text-base flex-1">
                <x-icon name="upload" class="w-5 h-5" /> Upload payment receipt
            </a>
            @endif
            @if($wa)
            <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn-secondary justify-center py-3.5 px-6 {{ ($showUpload ?? true) ? '' : 'flex-1' }}">
                <x-icon name="chat" class="w-5 h-5" /> WhatsApp us
            </a>
            @endif
        </div>
        @endif
        @if(\App\Support\PaymentDetails::whatsappDisplay())
        <p class="text-xs text-gray-500 -mt-3">Questions about paying? WhatsApp {{ \App\Support\PaymentDetails::whatsappDisplay() }}.</p>
        @endif
    </div>
</div>
