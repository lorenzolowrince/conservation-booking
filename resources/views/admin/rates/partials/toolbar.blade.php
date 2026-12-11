{{-- Rate card picker shown at the top of every Visitor Rates screen.
     $keep: query values to carry over when switching card (area, market...). --}}
@php
    $keep = $keep ?? [];
    $statusClass = [
        'ACTIVE' => 'bg-green-100 text-green-800',
        'DRAFT' => 'bg-amber-100 text-amber-800',
        'ARCHIVED' => 'bg-gray-100 text-gray-600',
    ];
@endphp
<div class="bg-white rounded-xl border border-gray-200 p-4 mb-5 flex flex-wrap items-center gap-x-4 gap-y-3">
    <form method="GET" class="flex items-center gap-2">
        @foreach($keep as $k => $v)
            @if($v !== null && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <label for="rate-card-picker" class="text-sm font-medium text-gray-700 whitespace-nowrap">Rate card</label>
        <select id="rate-card-picker" name="card" class="rate-select min-w-0 max-w-[14rem] sm:max-w-72" onchange="this.form.submit()">
            @foreach($cards as $c)
                <option value="{{ $c->id }}" @selected($c->id === $card->id)>{{ $c->name }} ({{ $c->status }})</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn-ghost text-sm py-1.5">Show</button></noscript>
    </form>
    <span class="badge {{ $statusClass[$card->status] ?? '' }}">{{ $card->status }}</span>
    <span class="text-xs text-gray-500">Valid {{ $card->valid_from->format('d M Y') }} – {{ $card->valid_to->format('d M Y') }}</span>

    <div class="w-full sm:w-auto sm:ml-auto text-xs">
        @if($quoting ?? false)
            <span class="text-gray-600">Quotation rates are taken from this card. The arrival date must fall within its validity.</span>
        @elseif($card->status === 'DRAFT')
            <span class="text-gray-600">Draft: changes are not live until the card is activated.</span>
        @elseif($editable)
            <span class="text-amber-800 font-medium">ACTIVE card: changes affect live prices. Each save asks you to confirm.</span>
        @else
            <span class="text-gray-600">Read-only. <a href="{{ route('admin.rates.cards.index') }}" class="text-forest-700 underline">Clone it to a draft</a> to make changes.</span>
        @endif
    </div>
</div>
