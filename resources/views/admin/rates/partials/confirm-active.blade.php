{{-- Confirmation checkbox for small forms (add row, delete) on an ACTIVE card. --}}
<input type="hidden" name="card" value="{{ $card->id }}">
@if($card->status === 'ACTIVE')
<label class="flex items-center gap-1.5 text-xs text-amber-900 whitespace-nowrap">
    <input type="checkbox" name="confirm_active" value="1" class="w-4 h-4 rounded text-amber-600" required>
    Live prices: confirm
</label>
@endif
