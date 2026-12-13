{{-- Money for the slice. Expects $finance (from Metrics::finance) and optional $areaQuery for links. --}}
@if($finance)
<section aria-labelledby="fin-h" class="mb-8">
    <div class="flex items-baseline justify-between gap-3 mb-3">
        <h2 id="fin-h" class="font-display font-bold text-gray-900">Money</h2>
        <p class="text-xs text-gray-500">Booking value is what the bookings are worth. Collected is money actually received, less refunds.</p>
    </div>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @include('admin.dashboard._tile', ['label' => 'Booking value', 'value' => 'RM ' . number_format($finance['value'], 0), 'note' => 'Bookings not cancelled'])
        @include('admin.dashboard._tile', ['label' => 'Collected', 'value' => 'RM ' . number_format($finance['collected'], 0), 'note' => 'Payments less refunds'])
        @include('admin.dashboard._tile', ['label' => 'Outstanding', 'value' => 'RM ' . number_format($finance['outstanding'], 0), 'note' => 'Still to be paid'])
        @include('admin.dashboard._tile', ['label' => 'Refunds', 'value' => 'RM ' . number_format($finance['refunds'], 0), 'note' => 'Money returned'])
    </div>
    @if($finance['partial'])
    <p class="text-xs text-gray-500 mt-2">Money is shown only for the areas where you may see financial information.</p>
    @endif
</section>
@endif
