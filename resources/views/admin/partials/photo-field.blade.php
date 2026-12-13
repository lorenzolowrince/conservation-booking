{{-- Optional single photo for a record. @param ?\Illuminate\Database\Eloquent\Model $model  @param ?string $url current photo URL --}}
<div class="space-y-2">
    <span class="form-label">Photo</span>
    @if(!empty($url))
    <div class="flex items-start gap-4">
        <img src="{{ $url }}" alt="" class="w-40 h-28 object-cover rounded-lg border border-gray-200">
        <label class="inline-flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300"> Remove this photo</label>
    </div>
    @endif
    <label class="sr-only" for="photo-field">{{ empty($url) ? 'Photo' : 'Replace photo' }}</label>
    <input id="photo-field" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="block text-sm">
    <p class="text-xs text-gray-500">JPEG, PNG or WebP, at least 640 pixels wide, up to 20 MB. Shown on the public area page. Use only photos you have the right to publish.</p>
</div>
