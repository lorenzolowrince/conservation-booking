<?php

// Public contact details, shown on the contact page and in the footer.
return [
    'contact' => [
        'phone' => '+60 87-870 000',
        'email' => 'conservation@yayasansabah.org',
        'address' => 'Wisma Yayasan Sabah, Kota Kinabalu, Sabah, Malaysia',
    ],

    // Homepage hero. `photo` is the default background, shipped in
    // public/images/hero/ as WebP sizes: landscape for wide screens, a 3:4
    // crop for portrait phones. Set it to null to use the first featured
    // area's uploaded cover photo instead. The photo is CC BY 2.0, so the
    // credit below is shown on the hero (required by the licence).
    'hero' => [
        'photo' => [
            'landscape' => [
                'images/hero/danum-fog-640.webp' => 640,
                'images/hero/danum-fog-1024.webp' => 1024,
                'images/hero/danum-fog-1600.webp' => 1600,
                'images/hero/danum-fog-2400.webp' => 2400,
            ],
            'portrait' => [
                'images/hero/danum-fog-portrait-600.webp' => 600,
                'images/hero/danum-fog-portrait-720.webp' => 720,
                'images/hero/danum-fog-portrait-900.webp' => 900,
                'images/hero/danum-fog-portrait-1200.webp' => 1200,
            ],
            'fallback' => 'images/hero/danum-fog-1600.webp',
            'credit' => [
                'title' => 'Morning fog over Danum Valley',
                'author' => 'Christopher Michel',
                'url' => 'https://commons.wikimedia.org/wiki/File:Morning_fog_over_Danum_Valley_(27329938517).jpg',
                'license' => 'CC BY 2.0',
                'license_url' => 'https://creativecommons.org/licenses/by/2.0/',
            ],
        ],

        // Focal point (CSS object-position) for an uploaded cover photo used
        // as the hero: landscape screens, then portrait phones.
        'position' => '50% 50%',
        'position_mobile' => '62% 50%',
    ],
];
