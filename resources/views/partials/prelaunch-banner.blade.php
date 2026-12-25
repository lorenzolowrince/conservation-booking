{{--
    "Online booking opens soon" bar on every public page while pre-launch mode
    is on (App\Services\PreLaunch). Visitors can close it for the rest of
    their visit; the booking form stays closed either way. Staff see a
    reminder instead, since the form still opens for them. Hidden while the
    system-status notice is showing, and on pages that set
    @section('hide_prelaunch_banner').
--}}
@php
    $preLaunch = app(\App\Services\PreLaunch::class);
    $showPreLaunch = $preLaunch->isOn()
        && ! $__env->hasSection('hide_prelaunch_banner')
        && ! app(\App\Services\SystemStatus::class)->blocksPublicBooking();
@endphp
@if($showPreLaunch)
@php($isStaff = $preLaunch->bypasses(auth()->user()))
<div x-data="{ shown: sessionStorage.getItem('prelaunch-banner-closed') !== '1' }" x-show="shown"
     class="fixed inset-x-0 bottom-0 z-[60] p-3 sm:p-4 pointer-events-none" role="region" aria-label="Website announcement">
    <div data-bottom-bar class="pointer-events-auto mx-auto max-w-3xl bg-earth-50 text-gray-900 rounded-2xl shadow-2xl ring-1 ring-earth-300 px-5 py-4 flex items-start gap-4">
        <x-icon name="information" class="w-6 h-6 mt-0.5 shrink-0 text-earth-700" />
        <div class="min-w-0 flex-1 text-sm">
            @if($isStaff)
                <p class="font-bold">Pre-launch mode is on</p>
                <p class="mt-1 leading-relaxed">The public cannot book online and sees this notice. You can still open the booking form because you are signed in as staff. Bookings you send from it are real.</p>
            @else
                <p class="font-bold">Online booking opens soon</p>
                <p class="mt-1 leading-relaxed">{{ $preLaunch->message() }}</p>
                <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 font-semibold">
                    <a href="{{ route('contact') }}" class="text-forest-800 underline underline-offset-2 hover:text-forest-950">Contact reservations</a>
                    <a href="{{ route('enquiry.create') }}" class="text-forest-800 underline underline-offset-2 hover:text-forest-950">Send an enquiry</a>
                </p>
            @endif
        </div>
        <button type="button" @click="shown = false; sessionStorage.setItem('prelaunch-banner-closed', '1')"
                class="-mr-2 -mt-1 p-2 rounded-lg text-gray-500 hover:text-gray-900 hover:bg-earth-100" aria-label="Close announcement">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
        </button>
    </div>
</div>
@endif
