{{-- One figure. $label, $value, optional $note, $href. --}}
<div class="bg-white rounded-xl border border-gray-200 p-4">
    <div class="text-xs text-gray-500">{{ $label }}</div>
    <div class="text-2xl font-semibold text-gray-900 mt-1">
        @if(! empty($href))<a href="{{ $href }}" class="hover:text-forest-700">{{ $value }}</a>@else{{ $value }}@endif
    </div>
    @if(! empty($note))<div class="text-[11px] text-gray-500 mt-0.5">{{ $note }}</div>@endif
</div>
