@extends('layouts.admin')

@section('title', 'Edit ' . $area->short_name)
@section('page_title', 'Edit: ' . $area->short_name)

@section('content')

<div class="max-w-2xl">
    <form action="{{ route('admin.areas.update', $area) }}" method="POST" class="space-y-5">
        @csrf @method('PATCH')

        @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
        @endif

        <div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label" for="code">Code</label>
                    <input id="code" type="text" class="form-input bg-gray-50 text-gray-500" value="{{ $area->code }}" disabled>
                    <p class="text-xs text-gray-400 mt-1">Fixed: used in booking references and rate cards.</p>
                </div>
                <div>
                    <label class="form-label" for="short_name">Short Name <span class="text-red-500">*</span></label>
                    <input id="short_name" type="text" name="short_name" class="form-input" value="{{ old('short_name', $area->short_name) }}" maxlength="255" required>
                    <p class="text-xs text-gray-400 mt-1">Shown on cards, lists and the booking form.</p>
                </div>
            </div>
            <div>
                <label class="form-label" for="name">Full Name <span class="text-red-500">*</span></label>
                <input id="name" type="text" name="name" class="form-input" value="{{ old('name', $area->name) }}" required>
            </div>
            <div>
                <label class="form-label">Description <span class="text-red-500">*</span></label>
                <textarea name="description" rows="3" class="form-input">{{ old('description', $area->description) }}</textarea>
            </div>
            <div>
                <label class="form-label">About (Full)</label>
                <textarea name="about" rows="5" class="form-input">{{ old('about', $area->about) }}</textarea>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Location</label>
                    <input type="text" name="location" class="form-input" value="{{ old('location', $area->location) }}" required>
                </div>
                <div>
                    <label class="form-label" for="contact_phone">Contact phone</label>
                    <input type="text" id="contact_phone" name="contact_phone" maxlength="50" class="form-input" value="{{ old('contact_phone', $area->contact_phone) }}">
                </div>
                <div>
                    <label class="form-label" for="contact_email">Contact email</label>
                    <input type="email" id="contact_email" name="contact_email" class="form-input" value="{{ old('contact_email', $area->contact_email) }}">
                </div>
                <div class="col-span-2">
                    <label class="form-label" for="address">Address</label>
                    <textarea id="address" name="address" rows="2" maxlength="1000" class="form-input">{{ old('address', $area->address) }}</textarea>
                </div>
                <div class="col-span-2">
                    <label class="form-label" for="visitor_info">Visitor information</label>
                    <textarea id="visitor_info" name="visitor_info" rows="4" maxlength="5000" class="form-input" placeholder="Opening hours, permits, what to bring, rules, facilities for visitors">{{ old('visitor_info', $area->visitor_info) }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">Shown on the public page under "Visitor information". Leave empty to hide. A blank line starts a new paragraph.</p>
                </div>
                <div class="col-span-2">
                    <label class="form-label" for="directions">Getting there</label>
                    <textarea id="directions" name="directions" rows="4" maxlength="5000" class="form-input" placeholder="How to reach the area: nearest town or airport, road access, transfer arrangements">{{ old('directions', $area->directions) }}</textarea>
                </div>
                <div>
                    <label class="form-label" for="latitude">Map location: latitude</label>
                    <input type="number" step="0.000001" id="latitude" name="latitude" class="form-input" value="{{ old('latitude', $area->latitude) }}" placeholder="e.g. 4.964">
                </div>
                <div>
                    <label class="form-label" for="longitude">Longitude</label>
                    <input type="number" step="0.000001" id="longitude" name="longitude" class="form-input" value="{{ old('longitude', $area->longitude) }}" placeholder="e.g. 117.803">
                    <p class="text-xs text-gray-400 mt-1">Adds an "Open in Google Maps" link. Copy the numbers from Google Maps (right-click the place).</p>
                </div>
                <div>
                    <label class="form-label" for="highlights">Key highlights</label>
                    <textarea id="highlights" name="highlights" rows="5" maxlength="5000" class="form-input">{{ old('highlights', implode("\n", $area->highlights ?? [])) }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">One per line.</p>
                </div>
                <div>
                    <label class="form-label" for="wildlife">Wildlife visitors may see</label>
                    <textarea id="wildlife" name="wildlife" rows="5" maxlength="5000" class="form-input">{{ old('wildlife', implode("\n", $area->wildlife ?? [])) }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">One per line.</p>
                </div>
                <div>
                    <label class="form-label">Area (hectares)</label>
                    <input type="number" name="area_hectares" class="form-input" value="{{ old('area_hectares', $area->area_hectares) }}">
                </div>
                <div>
                    <label class="form-label">Difficulty</label>
                    <select name="difficulty_level" class="form-input" required>
                        @foreach(['easy', 'moderate', 'challenging'] as $d)
                        <option value="{{ $d }}" {{ old('difficulty_level', $area->difficulty_level) === $d ? 'selected' : '' }}>{{ ucfirst($d) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label">Best Time to Visit</label>
                    <input type="text" name="best_time_to_visit" class="form-input" value="{{ old('best_time_to_visit', $area->best_time_to_visit) }}">
                </div>
            </div>
            <div class="flex items-center gap-3">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" id="is_active" value="1" class="w-4 h-4 text-forest-600 rounded"
                       {{ old('is_active', $area->is_active) ? 'checked' : '' }}>
                <label for="is_active" class="text-sm text-gray-700 font-medium">Area is active (visible to public)</label>
            </div>
        </div>

        <div class="flex gap-3">
            <button type="submit" class="btn-primary">Save Changes</button>
            <a href="{{ route('admin.areas.show', $area) }}" class="btn-secondary">Cancel</a>
        </div>
    </form>

    {{-- ============================ Photos ============================ --}}
    <section class="mt-10 space-y-6" aria-labelledby="photos-heading">
        <div>
            <h2 id="photos-heading" class="text-lg font-semibold text-gray-900">Photos</h2>
            <p class="text-sm text-gray-500 mt-1">
                Use real photos of {{ $area->short_name }} that you have the right to publish. JPEG, PNG or WebP,
                at least {{ \App\Support\ResponsiveImage::MIN_WIDTH }}px wide, up to 20 MB. They're converted to fast-loading WebP automatically.
            </p>
        </div>

        @error('cover')<div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">{{ $message }}</div>@enderror
        @if($errors->has('photos') || $errors->has('photos.*'))
            <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">
                @foreach(collect($errors->get('photos'))->merge(collect($errors->get('photos.*'))->flatten())->unique() as $e)<div>{{ $e }}</div>@endforeach
            </div>
        @endif

        {{-- Cover --}}
        <div id="photos" class="bg-white rounded-xl border border-gray-200 p-6 scroll-mt-20">
            <h3 class="font-semibold text-gray-900">Cover photo</h3>
            <p class="text-sm text-gray-500 mt-1">The large image at the top of the area page and on its card. Landscape works best.</p>

            <div class="mt-4 grid sm:grid-cols-[220px_1fr] gap-5 items-start">
                <div class="relative aspect-[4/3] rounded-lg overflow-hidden bg-gray-100">
                    @if($area->cover_image_url)
                        <img src="{{ $area->cover_image_url }}" alt="Current cover photo" class="w-full h-full object-cover">
                    @else
                        <x-area-cover :area="$area" :index="$area->sort_order" :show-code="false" class="w-full h-full" />
                    @endif
                </div>
                <div class="space-y-3">
                    <form action="{{ route('admin.areas.cover.update', $area) }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <label for="cover" class="form-label">{{ $area->cover_image_url ? 'Replace cover photo' : 'Upload cover photo' }}</label>
                        <input type="file" id="cover" name="cover" accept="image/jpeg,image/png,image/webp" required
                               class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-forest-50 file:px-4 file:py-2 file:font-medium file:text-forest-800 hover:file:bg-forest-100">
                        <button type="submit" class="btn-primary">Upload</button>
                    </form>
                    @if($area->cover_image_url)
                        <form action="{{ route('admin.areas.cover.destroy', $area) }}" method="POST" onsubmit="return confirm('Remove the cover photo?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-700">Remove cover photo</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Gallery --}}
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="font-semibold text-gray-900">Gallery</h3>
            <p class="text-sm text-gray-500 mt-1">Shown on the area page and in the homepage gallery. Up to 24 photos.</p>

            <form action="{{ route('admin.areas.gallery.store', $area) }}" method="POST" enctype="multipart/form-data" class="mt-4 grid sm:grid-cols-[1fr_auto] gap-3 items-end">
                @csrf
                <div class="space-y-3">
                    <div>
                        <label for="photos" class="form-label">Add photos</label>
                        <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" required
                               class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-forest-50 file:px-4 file:py-2 file:font-medium file:text-forest-800 hover:file:bg-forest-100">
                    </div>
                    <div>
                        <label for="gallery-alt" class="form-label">Description <span class="font-normal text-gray-500">(optional, applied to all; edit each below)</span></label>
                        <input type="text" id="gallery-alt" name="alt" maxlength="200" class="form-input" placeholder="e.g. Morning mist over the Danum Valley canopy">
                    </div>
                </div>
                <button type="submit" class="btn-primary">Upload</button>
            </form>

            @php($gallery = $area->gallery)
            @if($gallery->isNotEmpty())
                <form id="gallery-delete" action="{{ route('admin.areas.gallery.destroy', $area) }}" method="POST" onsubmit="return confirm('Remove this photo?')">
                    @csrf @method('DELETE')
                </form>

                <form action="{{ route('admin.areas.gallery.update', $area) }}" method="POST" class="mt-6"
                      x-data="{ photos: @js($gallery->map(fn ($p) => ['key' => $p['key'], 'alt' => $p['alt'], 'src' => \App\Support\ResponsiveImage::url($p['key'], 640)])) ,
                                move(i, d) { const j = i + d; if (j < 0 || j >= this.photos.length) return; [this.photos[i], this.photos[j]] = [this.photos[j], this.photos[i]]; } }">
                    @csrf @method('PATCH')
                    <ul class="grid sm:grid-cols-2 gap-4">
                        <template x-for="(photo, i) in photos" :key="photo.key">
                            <li class="rounded-lg border border-gray-200 overflow-hidden">
                                <img :src="photo.src" :alt="photo.alt" class="w-full aspect-[3/2] object-cover bg-gray-100" loading="lazy">
                                <div class="p-3 space-y-2">
                                    <input type="hidden" :name="`photos[${i}][key]`" :value="photo.key">
                                    <label :for="`alt-${i}`" class="form-label">Description</label>
                                    <input type="text" :id="`alt-${i}`" :name="`photos[${i}][alt]`" x-model="photo.alt" maxlength="200" class="form-input" placeholder="What does this photo show?">
                                    <div class="flex items-center justify-between gap-2 pt-1">
                                        <div class="flex gap-1">
                                            <button type="button" class="btn-ghost px-3 py-1.5 text-sm" @click="move(i, -1)" :disabled="i === 0" :aria-label="`Move photo ${i + 1} earlier`">&larr;</button>
                                            <button type="button" class="btn-ghost px-3 py-1.5 text-sm" @click="move(i, 1)" :disabled="i === photos.length - 1" :aria-label="`Move photo ${i + 1} later`">&rarr;</button>
                                        </div>
                                        <button type="submit" form="gallery-delete" name="key" :value="photo.key" class="text-sm font-medium text-red-600 hover:text-red-700">Remove</button>
                                    </div>
                                </div>
                            </li>
                        </template>
                    </ul>
                    <button type="submit" class="btn-primary mt-4">Save descriptions &amp; order</button>
                </form>
            @endif
        </div>
    </section>
</div>

@endsection
