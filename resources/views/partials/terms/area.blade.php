{{-- Area page: trekking prices, booking terms and the filming link (config/area_terms.php). --}}
@php
    $terms = config('area_terms');
    $policies = $terms['policies'][$area->code] ?? [];
    $trek = $terms['trekking'][$area->code] ?? null;
    $filming = in_array($area->code, $terms['filming']['areas'] ?? [], true);
@endphp
@if($policies || $trek || $filming)
<section id="terms" class="section scroll-mt-24 bg-white border-t border-gray-200/80" aria-labelledby="terms-heading">
    <div class="container-page">
        <p class="eyebrow"><span class="w-6 h-px bg-forest-500" aria-hidden="true"></span>Before you book</p>
        <h2 id="terms-heading" class="section-title mt-4">Rates, terms and policies</h2>

        @if($trek)
        <div class="mt-8" x-data="{ market: 'Malaysian', stay: '{{ array_key_first(reset($trek['prices'])) }}' }">
            <h3 class="text-xl font-display font-semibold text-gray-900">{{ $trek['title'] }}</h3>
            <p class="text-sm text-gray-600 mt-1">Includes {{ lcfirst($trek['includes']) }}</p>
            <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Rate and stay">
                @foreach(array_keys($trek['prices']) as $m)
                <button type="button" @click="market = '{{ $m }}'" :aria-pressed="(market === '{{ $m }}').toString()"
                        :class="market === '{{ $m }}' ? 'bg-forest-800 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-300'" class="rounded-full px-4 min-h-10 text-sm font-medium">{{ $m }}</button>
                @endforeach
                <span class="w-px bg-gray-200 mx-1" aria-hidden="true"></span>
                @foreach(array_keys(reset($trek['prices'])) as $s)
                <button type="button" @click="stay = '{{ $s }}'" :aria-pressed="(stay === '{{ $s }}').toString()"
                        :class="stay === '{{ $s }}' ? 'bg-forest-800 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-300'" class="rounded-full px-4 min-h-10 text-sm font-medium">{{ $s }}</button>
                @endforeach
            </div>
            @foreach($trek['prices'] as $m => $byStay)
            @foreach($byStay as $s => $rows)
            <div x-show="market === '{{ $m }}' && stay === '{{ $s }}'" @if(! ($loop->parent->first && $loop->first)) x-cloak @endif class="mt-4 overflow-x-auto rounded-2xl ring-1 ring-gray-200">
                <table class="w-full text-sm" style="font-variant-numeric: tabular-nums">
                    <caption class="sr-only">{{ $trek['title'] }}, {{ $m }}, {{ $s }}, RM per person by group size</caption>
                    <thead class="bg-gray-50 text-xs text-gray-600">
                        <tr>
                            <th scope="col" class="text-left px-4 py-2.5 font-semibold">Group size</th>
                            @foreach($trek['rooms'] as $room)<th scope="col" class="text-right px-4 py-2.5 font-semibold min-w-[7.5rem]">{{ $room }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($rows as $i => $row)
                        <tr>
                            <th scope="row" class="text-left px-4 py-2 font-medium text-gray-900">{{ $i + 1 }} {{ Str::plural('person', $i + 1) }}</th>
                            @foreach($row as $price)
                            <td class="text-right px-4 py-2 {{ $price === null ? 'text-gray-400' : 'text-gray-900' }}">{{ $price === null ? 'Not offered' : 'RM ' . number_format($price) }}</td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endforeach
            @endforeach
            <p class="text-xs text-gray-500 mt-3">{{ $trek['note'] }}</p>
            <a href="{{ route('enquiry.create', ['destination' => $area->slug]) }}" class="btn-primary mt-4 inline-flex">Enquire about trekking</a>
        </div>
        @endif

        @if($policies)
        <div class="mt-10 grid md:grid-cols-2 gap-8">
            @foreach($policies as $key)
                @include('partials.terms.policy-list', ['key' => $key])
            @endforeach
        </div>
        @endif

        @if($filming)
        <p class="mt-10 text-sm text-gray-700 rounded-2xl bg-canvas ring-1 ring-gray-200 px-5 py-4">
            <x-icon name="information" class="w-4 h-4 inline -mt-0.5 text-forest-600" />
            Filming or professional photography in {{ $area->short_name }} needs permission and a fee.
            <a href="{{ route('filming') }}" class="text-forest-700 font-medium hover:underline">See the filming and photography procedure and fees</a>.
        </p>
        @endif
    </div>
</section>
@endif
