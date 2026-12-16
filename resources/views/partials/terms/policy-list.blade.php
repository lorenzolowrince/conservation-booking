{{-- One policy block from config/area_terms.php. $key: payment, booking or insurance. --}}
@php $policy = config("area_terms.$key"); @endphp
@if($policy)
<div>
    <h3 class="text-lg font-display font-semibold text-gray-900">{{ $policy['title'] }}</h3>
    <ul class="mt-2 space-y-1.5 text-sm text-gray-700 leading-relaxed">
        @foreach($policy['points'] as $point)
        <li class="flex gap-2"><x-icon name="check" class="w-4 h-4 mt-0.5 text-forest-600 shrink-0" /><span>{{ $point }}</span></li>
        @endforeach
    </ul>
</div>
@endif
