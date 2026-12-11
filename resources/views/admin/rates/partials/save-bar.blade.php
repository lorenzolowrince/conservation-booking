{{-- Hidden card id + Save button (+ confirmation on an ACTIVE card). Put inside each editing form. --}}
<input type="hidden" name="card" value="{{ $card->id }}">
@if($editable)
<div class="flex flex-wrap items-center justify-end gap-3 {{ $class ?? 'px-4 py-3 border-t border-gray-100 bg-gray-50/60' }}">
    <span data-unsaved class="hidden text-xs font-medium text-amber-700 mr-auto">Unsaved changes are highlighted.</span>
    @if($card->status === 'ACTIVE')
    <label class="flex items-center gap-2 text-xs text-amber-900">
        <input type="checkbox" name="confirm_active" value="1" class="w-4 h-4 rounded text-amber-600" required>
        I understand this changes live prices
    </label>
    @endif
    <button type="submit" class="btn-primary text-sm py-2 px-5">{{ $saveLabel ?? 'Save' }}</button>
</div>
@endif
