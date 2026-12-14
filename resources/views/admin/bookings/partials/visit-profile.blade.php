{{-- Day Visit: visitor profile and activity preferences the guest gave when booking. --}}
@if($booking->visit_profile)
<div class="bg-white rounded-xl border border-gray-200 p-6">
    <h2 class="font-display font-bold text-gray-900 mb-4">Day Visit Profile</h2>
    <dl class="grid grid-cols-2 gap-4 text-sm">
        <div>
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Booking ID</dt>
            <dd class="font-semibold font-mono">{{ $booking->booking_ref }}</dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Booking date</dt>
            <dd class="font-semibold">{{ $booking->created_at->timezone(\App\Services\SystemStatus::DISPLAY_TIMEZONE)->format('d M Y') }}</dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Visit date</dt>
            <dd class="font-semibold">{{ $booking->check_in_date->format('d M Y') }}</dd>
        </div>
        <div>
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">Group size</dt>
            <dd class="font-semibold">{{ $booking->num_adults + $booking->num_children }}
                <span class="font-normal text-gray-500">({{ $booking->num_adults }} {{ Str::plural('adult', $booking->num_adults) }}, {{ $booking->num_children }} {{ $booking->num_children === 1 ? 'child' : 'children' }})</span></dd>
        </div>
        @foreach(\App\Support\DayVisitProfile::answers($booking->visit_profile, 'profile') as $label => $answer)
        <div class="{{ $label === 'Primary purpose of visit' ? 'col-span-2' : '' }}">
            <dt class="text-xs text-gray-400 uppercase tracking-wide mb-0.5">{{ $label }}</dt>
            <dd class="font-semibold break-words">{{ $answer }}</dd>
        </div>
        @endforeach
    </dl>

    @php $prefs = \App\Support\DayVisitProfile::answers($booking->visit_profile, 'activity'); @endphp
    <div class="mt-5 pt-5 border-t border-gray-100">
        <h3 class="text-xs text-gray-400 uppercase tracking-wide mb-3">Activity preferences</h3>
        @if($prefs)
        <dl class="grid grid-cols-2 gap-4 text-sm">
            @foreach($prefs as $label => $answer)
            <div>
                <dt class="text-xs text-gray-400 mb-0.5">{{ $label }}</dt>
                <dd class="font-semibold">{{ $answer }}</dd>
            </div>
            @endforeach
        </dl>
        @else
        <p class="text-sm text-gray-500">No activity preferences given.</p>
        @endif
    </div>
</div>
@endif
