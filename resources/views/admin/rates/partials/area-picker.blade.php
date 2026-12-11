{{-- Area selector. $keep: extra query values to carry (market...). --}}
<form method="GET" class="flex items-center gap-2 min-w-0 max-w-full">
    <input type="hidden" name="card" value="{{ $card->id }}">
    @foreach(($keep ?? []) as $k => $v)
        @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
    @endforeach
    <label for="area-picker" class="text-sm font-medium text-gray-700">Area</label>
    <select id="area-picker" name="area" class="rate-select min-w-0 max-w-[15rem] sm:max-w-sm" onchange="this.form.submit()">
        @foreach($areas as $a)
            <option value="{{ $a->id }}" @selected($a->id === $area?->id)>{{ $a->name }} ({{ $a->code }})</option>
        @endforeach
    </select>
    <noscript><button type="submit" class="btn-ghost text-sm py-1.5">Show</button></noscript>
</form>
