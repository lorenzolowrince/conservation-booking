{{--
    Swipeable photo row with a full-screen viewer.

    <x-photo-gallery :photos="$area->gallery" label="Danum Valley photos" />

    photos: [{src, srcset, large, alt, width, height, caption?, href?}, …]
    Without JavaScript it is a native scroll-snap row; resources/js/gallery.js
    (loaded only when a gallery is on the page) upgrades it to Swiper and
    opens photos in a <dialog>.
--}}
@props(['photos', 'label' => 'Photo gallery', 'dark' => false])

@php($photos = collect($photos)->values())

@if($photos->isNotEmpty())
<div {{ $attributes->merge(['class' => 'relative']) }} data-gallery role="region" aria-roledescription="carousel" aria-label="{{ $label }}">
    <div class="swiper gallery-swiper">
        <ul class="swiper-wrapper">
            @foreach($photos as $i => $photo)
            <li class="swiper-slide gallery-slide" style="--ar: {{ round($photo['width'] / max(1, $photo['height']), 4) }}">
                <button type="button" class="group block w-full h-full overflow-hidden rounded-xl bg-forest-900/10 focus-visible:outline-offset-4"
                        data-gallery-open="{{ $i }}" aria-label="View larger{{ $photo['alt'] ? ': '.$photo['alt'] : ' (photo '.($i + 1).')' }}">
                    <img src="{{ $photo['src'] }}" srcset="{{ $photo['srcset'] }}" sizes="(min-width: 1024px) 40vw, 80vw"
                         width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" alt="{{ $photo['alt'] }}"
                         loading="lazy" decoding="async"
                         class="w-full h-full object-cover transition-transform duration-700 ease-out group-hover:scale-[1.03]">
                </button>
                @if(! empty($photo['caption']))
                    <p class="mt-2.5 text-sm {{ $dark ? 'text-forest-100/75' : 'text-gray-600' }}">
                        @if(! empty($photo['href']))
                            <a href="{{ $photo['href'] }}" class="font-medium {{ $dark ? 'text-white hover:text-earth-200' : 'text-gray-900 hover:text-forest-700' }}">{{ $photo['caption'] }}</a>
                        @else
                            {{ $photo['caption'] }}
                        @endif
                    </p>
                @endif
            </li>
            @endforeach
        </ul>
    </div>

    @if($photos->count() > 1)
    <div class="mt-6 flex items-center gap-3" data-gallery-controls hidden>
        <button type="button" class="gallery-nav {{ $dark ? 'gallery-nav-dark' : '' }}" data-gallery-prev aria-label="Previous photos">
            <x-icon name="arrow-left" class="w-5 h-5" />
        </button>
        <button type="button" class="gallery-nav {{ $dark ? 'gallery-nav-dark' : '' }}" data-gallery-next aria-label="Next photos">
            <x-icon name="arrow-right" class="w-5 h-5" />
        </button>
        <p class="ml-2 text-sm tabular-nums {{ $dark ? 'text-forest-100/70' : 'text-gray-500' }}" data-gallery-count aria-hidden="true"></p>
    </div>
    @endif

    <dialog class="gallery-dialog" aria-label="{{ $label }}">
        <figure class="flex h-full flex-col">
            <div class="relative flex-1 min-h-0 flex items-center justify-center p-4 sm:p-10">
                <img alt="" class="max-h-full max-w-full object-contain rounded-md" data-gallery-full>
            </div>
            <figcaption class="flex items-center gap-3 px-4 pb-4 sm:px-10 sm:pb-8 text-white">
                <p class="flex-1 text-sm text-white/80" data-gallery-caption></p>
                <span class="text-sm tabular-nums text-white/60" data-gallery-position></span>
                <button type="button" class="gallery-nav gallery-nav-dark" data-gallery-full-prev aria-label="Previous photo"><x-icon name="arrow-left" class="w-5 h-5" /></button>
                <button type="button" class="gallery-nav gallery-nav-dark" data-gallery-full-next aria-label="Next photo"><x-icon name="arrow-right" class="w-5 h-5" /></button>
                <button type="button" class="gallery-nav gallery-nav-dark" data-gallery-close aria-label="Close"><x-icon name="x" class="w-5 h-5" /></button>
            </figcaption>
        </figure>
    </dialog>
    <script type="application/json" data-gallery-photos>@json($photos->map(fn ($p) => ['src' => $p['large'], 'alt' => $p['alt'], 'caption' => $p['caption'] ?? null]))</script>
</div>
@endif
