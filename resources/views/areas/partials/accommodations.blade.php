@if($area->accommodationTypes->count() > 0)
<section class="panel p-6" aria-labelledby="accommodations-{{ $area->id }}">
    <h2 id="accommodations-{{ $area->id }}" class="font-display font-semibold text-xl text-gray-900">Accommodations</h2>
    <ul class="mt-4 divide-y divide-gray-200">
        @foreach($area->accommodationTypes as $acc)
        <li class="py-3.5 first:pt-0 last:pb-0">
            <div class="flex justify-between items-baseline gap-3">
                <span class="font-medium text-gray-900">{{ $acc->name }}</span>
                <span class="text-forest-800 font-semibold whitespace-nowrap">RM {{ number_format($acc->price_per_night, 0) }}<span class="text-gray-500 font-normal text-xs">/night</span></span>
            </div>
            <div class="text-gray-500 text-xs capitalize mt-1">{{ $acc->type }} · max {{ $acc->capacity }} pax</div>
        </li>
        @endforeach
    </ul>
</section>
@endif
