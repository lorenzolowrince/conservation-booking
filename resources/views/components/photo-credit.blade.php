{{--
    Attribution line for a licensed photo (CC BY / BY-SA require it).
    <x-photo-credit :credit="$area->cover_credit" class="text-right" />
--}}
@props(['credit'])

@if($credit)
<p {{ $attributes->merge(['class' => 'text-[11px] leading-snug text-gray-500']) }}>
    Photo: <a href="{{ $credit['url'] }}" class="underline decoration-gray-300 underline-offset-2 hover:text-gray-800" rel="noopener">{{ $credit['title'] }}</a>
    by {{ $credit['author'] }}, <a href="{{ $credit['license_url'] }}" class="underline decoration-gray-300 underline-offset-2 hover:text-gray-800" rel="noopener license">{{ $credit['license'] }}</a>
</p>
@endif
