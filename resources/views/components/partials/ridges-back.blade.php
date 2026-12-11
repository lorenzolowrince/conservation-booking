<defs>
    <linearGradient id="{{ $id }}a" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="#385f42" stop-opacity="0.55"/>
        <stop offset="1" stop-color="#385f42" stop-opacity="0.05"/>
    </linearGradient>
    <linearGradient id="{{ $id }}b" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="#223c2a"/>
        <stop offset="1" stop-color="#223c2a" stop-opacity="0.35"/>
    </linearGradient>
</defs>
<path fill="url(#{{ $id }}a)" d="M0 150C120 105 220 140 320 100S520 30 640 80 860 150 980 95 1200 25 1320 70 1440 110 1440 110V320H0Z"/>
<path fill="url(#{{ $id }}b)" d="M0 205C140 165 260 195 380 155S600 115 720 165 940 215 1080 155 1300 115 1440 165V320H0Z"/>
