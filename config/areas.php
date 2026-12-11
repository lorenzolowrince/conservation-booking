<?php

/*
|--------------------------------------------------------------------------
| Conservation area identities
|--------------------------------------------------------------------------
| Presentation only: each area's visual character on the public site.
| Keyed by the area's code. Names, descriptions and facts stay in the
| database (edited in the admin); this file only holds design choices.
|
| featured  The five conservation areas given the large, image-led
|           treatment. Other active areas (rehabilitation and restoration
|           projects) are listed in a smaller group beneath them.
| theme     Short eyebrow label.
| headline  Display line on the area page, under the official name.
| tint      Dark overlay colour over photos and the hero background.
| accent    Light accent used on dark backgrounds (eyebrows, italics).
| palette   Illustrated cover palette (0–4, see components/area-cover)
|           shown until a cover photo is uploaded.
*/

return [

    'featured' => ['DVCA', 'MBCA', 'ICCA', 'SCCA', 'TRCA'],

    'identity' => [
        'DVCA' => [
            'theme' => 'Ancient rainforest',
            'headline' => 'Discover the ancient rainforests of Borneo',
            'tint' => '#0e1c13',
            'accent' => '#e0b07e',
            'palette' => 0,
        ],
        'MBCA' => [
            'theme' => 'The lost world',
            'headline' => 'Enter the lost world of Borneo',
            'tint' => '#18211f',
            'accent' => '#d6c8a9',
            'palette' => 4,
        ],
        'ICCA' => [
            'theme' => 'The hidden valley',
            'headline' => 'Explore the hidden valley of Borneo',
            'tint' => '#1f1810',
            'accent' => '#e0b07e',
            'palette' => 2,
        ],
        'SCCA' => [
            'theme' => 'Coast & mangrove',
            'headline' => 'Where rainforest meets the sea',
            'tint' => '#0d2122',
            'accent' => '#9cbfc1',
            'palette' => 1,
        ],
        'TRCA' => [
            'theme' => 'River & rainforest',
            'headline' => 'Reconnect with nature along the river',
            'tint' => '#112016',
            'accent' => '#b2c09a',
            'palette' => 3,
        ],
        'INFAPRO' => [
            'theme' => 'Forest rehabilitation',
            'headline' => null,
            'tint' => '#112016',
            'accent' => '#b2c09a',
            'palette' => 3,
        ],
        'INIKEA' => [
            'theme' => 'Forest restoration',
            'headline' => null,
            'tint' => '#0e1c13',
            'accent' => '#e0b07e',
            'palette' => 0,
        ],
    ],

    'default' => [
        'theme' => 'Conservation area',
        'headline' => null,
        'tint' => '#0e1c13',
        'accent' => '#e0b07e',
        'palette' => 0,
    ],

];
