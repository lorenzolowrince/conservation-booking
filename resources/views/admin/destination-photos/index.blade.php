@extends('layouts.admin')

@section('title', 'Destination Photos')
@section('page_title', 'Destination Photos')

@section('content')

<p class="text-sm text-gray-600 mb-6 max-w-3xl">
    Photos for the destinations on the website that are not a conservation area. They show on the homepage
    (“Explore Our Destinations”), the Destinations page and the destination's own page. Conservation areas and
    restoration projects have their photo on their own page under
    <a href="{{ route('admin.areas.index') }}" class="text-forest-700 font-medium hover:underline">Conservation Areas</a>.
</p>

@if(! $canEdit)
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800 mb-6 max-w-3xl">
        You can see these photos but not change them. Changing them needs the photo permission with “All areas”.
    </div>
@endif

@if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700 mb-6 max-w-3xl">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
@endif

<div class="space-y-6 max-w-4xl">
    @forelse($destinations as $d)
    <section class="bg-white rounded-xl border border-gray-200 p-6" aria-labelledby="dest-{{ $d['key'] }}">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="dest-{{ $d['key'] }}" class="text-lg font-semibold text-gray-900">{{ $d['name'] }}</h2>
            <a href="{{ route('destinations.show', $d['key']) }}" target="_blank" rel="noopener" class="text-sm font-medium text-forest-700 hover:underline">View on the website ↗</a>
        </div>

        <div class="mt-4 grid sm:grid-cols-[260px_1fr] gap-6 items-start">
            <div class="relative aspect-[3/2] rounded-lg overflow-hidden bg-gray-100">
                @if($d['photo'])
                    <img src="{{ $d['photo']['url'] }}" alt="Current photo of {{ $d['name'] }}" class="w-full h-full object-cover">
                @else
                    <div class="absolute inset-0 flex items-center justify-center text-center p-4 text-sm text-white/85"
                         style="background: linear-gradient(155deg, color-mix(in oklab, {{ $d['tint'] ?? '#16301f' }} 62%, #3d6447) 0%, {{ $d['tint'] ?? '#16301f' }} 70%)">
                        No photo yet: the website shows a plain coloured panel.
                    </div>
                @endif
            </div>

            <div class="space-y-4">
                @if($d['photo'] && ! $d['record'])
                    <p class="text-sm text-gray-500">This photo is a file built into the website. Upload one here to replace it.</p>
                @endif

                @if($canEdit)
                <form action="{{ route('admin.destination-photos.update', $d['key']) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label for="photo-{{ $d['key'] }}" class="form-label">{{ $d['record'] ? 'Replace photo' : 'Upload photo' }}</label>
                        <input type="file" id="photo-{{ $d['key'] }}" name="photo" accept="image/jpeg,image/png,image/webp" @unless($d['record']) required @endunless
                               class="block w-full text-sm text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-forest-50 file:px-4 file:py-2 file:font-medium file:text-forest-800 hover:file:bg-forest-100">
                        <p class="text-xs text-gray-500 mt-1.5">
                            JPEG, PNG or WebP, at least {{ \App\Support\ResponsiveImage::MIN_WIDTH }}px wide, up to 20 MB. Landscape works best.
                            It's converted to fast-loading WebP automatically.
                        </p>
                    </div>
                    <div>
                        <label for="credit-{{ $d['key'] }}" class="form-label">Photo credit <span class="font-normal text-gray-500">(optional)</span></label>
                        <input type="text" id="credit-{{ $d['key'] }}" name="credit" maxlength="200" class="form-input"
                               value="{{ old('credit', $d['record']?->credit) }}" placeholder="e.g. Photo: Hello Sabah">
                        <p class="text-xs text-gray-500 mt-1.5">Shown in small text on the photo. Add it when the owner asks to be credited.</p>
                    </div>
                    <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-800">
                        Only use photos Yayasan Sabah owns or has written permission to publish.
                    </div>
                    <button type="submit" class="btn-primary">{{ $d['record'] ? 'Save' : 'Upload' }}</button>
                </form>
                @elseif($d['record']?->credit)
                    <p class="text-sm text-gray-600">Credit: {{ $d['record']->credit }}</p>
                @endif

                @if($canDelete && $d['record'])
                    <form action="{{ route('admin.destination-photos.destroy', $d['key']) }}" method="POST"
                          onsubmit="return confirm(@js('Remove the photo of '.$d['name'].'?'))">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-700">Remove photo</button>
                    </form>
                @endif
            </div>
        </div>
    </section>
    @empty
        <p class="text-sm text-gray-600">Every destination on the website is a conservation area, so their photos are managed under Conservation Areas.</p>
    @endforelse
</div>

@endsection
