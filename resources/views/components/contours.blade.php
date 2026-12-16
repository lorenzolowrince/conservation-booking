{{--
    Topographic contour lines: the artwork for a destination that has no photo
    yet. Concentric, slightly irregular rings around two "hills", drawn in
    currentColor at a hairline, so it reads as a map, not a missing image.
    Decorative only. Size it with the parent (it covers it).

    <x-contours class="text-white/15" />
--}}
@php
    $ring = 'M0-1C.62-1 1.04-.52 1-.02 .97.58.48 1.06-.12 1-.72.95-1.06.42-.96-.16-.86-.7-.5-1 0-1Z';
    $hills = [[470, 150, 17, 22, -18], [150, 420, 12, 26, 24]];
@endphp
<svg {{ $attributes->merge(['class' => 'absolute inset-0 w-full h-full']) }} viewBox="0 0 640 520" preserveAspectRatio="xMidYMid slice"
     fill="none" stroke="currentColor" aria-hidden="true">
    @foreach($hills as [$x, $y, $count, $step, $turn])
        <g transform="translate({{ $x }} {{ $y }}) rotate({{ $turn }})">
            @for($i = 1; $i <= $count; $i++)
                <path d="{{ $ring }}" vector-effect="non-scaling-stroke" stroke-width="{{ $i % 5 === 0 ? 1.4 : 0.8 }}"
                      transform="rotate({{ $i * 4 }}) scale({{ $i * $step }} {{ $i * $step * (0.82 + ($i % 3) * 0.03) }})" />
            @endfor
        </g>
    @endforeach
</svg>
