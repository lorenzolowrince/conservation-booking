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
| tint      Dark overlay colour over photos, and the plain panel shown
|           when an area has no photo yet.
| accent    Light accent used on dark backgrounds (eyebrows, italics).
| photo     Default cover photo, shipped in public/images/areas/ as
|           {src}-{width}.webp, used until a photo is uploaded in the admin.
|           Freely licensed photos taken in the area; `credit` is shown
|           on the area page and the photo credits page, as the licence
|           requires. `position` is the CSS object-position focal point.
*/

return [

    'featured' => ['DVCA', 'MBCA', 'ICCA', 'SCCA', 'TRCA'],

    'identity' => [
        'DVCA' => [
            'photo' => [
                'src' => 'images/areas/danum-canopy',
                'widths' => [640, 960, 1280, 1920],
                'position' => '50% 85%',
                'credit' => [
                    'title' => 'Primary Rainforest',
                    'author' => 'Gido',
                    'url' => 'https://commons.wikimedia.org/wiki/File:Primary_Rainforest_(10623380025).jpg',
                    'license' => 'CC BY 2.0',
                    'license_url' => 'https://creativecommons.org/licenses/by/2.0/',
                ],
            ],
            'theme' => 'Ancient rainforest',
            'headline' => 'Discover the ancient rainforests of Borneo',
            'tint' => '#0e1c13',
            'accent' => '#e0b07e',
        ],
        'MBCA' => [
            'photo' => [
                'src' => 'images/areas/maliau-waterfall',
                'widths' => [640, 992],
                'position' => '72% 50%',
                'credit' => [
                    'title' => 'Maliau Basin Waterfall',
                    'author' => 'Dhlim2007',
                    'url' => 'https://commons.wikimedia.org/wiki/File:Maliau_Basin_Waterfall,_2018-05-06_at_23.56.49.jpg',
                    'license' => 'CC BY-SA 4.0',
                    'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/',
                ],
            ],
            'theme' => 'The lost world',
            'headline' => 'Enter the lost world of Borneo',
            'tint' => '#18211f',
            'accent' => '#d6c8a9',
        ],
        'ICCA' => [
            'theme' => 'The hidden valley',
            'headline' => 'Explore the hidden valley of Borneo',
            'tint' => '#1f1810',
            'accent' => '#e0b07e',
        ],
        'SCCA' => [
            'photo' => [
                'src' => 'images/areas/silam-darvel-bay',
                'widths' => [640, 960, 1280, 1920],
                'position' => '50% 50%',
                'credit' => [
                    'title' => 'Panoramic view from Tower of Heaven on Mount Silam over Darvel Bay (cropped)',
                    'author' => 'CEphoto, Uwe Aranas',
                    'url' => 'https://commons.wikimedia.org/wiki/File:Lahad-Datu_Sabah_Panoramic-view-from-Tower-of-Heaven-06.jpg',
                    'license' => 'CC BY-SA 3.0',
                    'license_url' => 'https://creativecommons.org/licenses/by-sa/3.0/',
                ],
            ],
            'theme' => 'Coast & mangrove',
            'headline' => 'Where rainforest meets the sea',
            'tint' => '#0d2122',
            'accent' => '#9cbfc1',
        ],
        'TRCA' => [
            'theme' => 'River & rainforest',
            'headline' => 'Reconnect with nature along the river',
            'tint' => '#112016',
            'accent' => '#b2c09a',
        ],
        'INFAPRO' => [
            'photo' => [
                'src' => 'images/areas/infapro-nursery',
                'widths' => [640, 1024],
                'position' => '50% 30%',
                'credit' => [
                    'title' => 'INFAPRO nursery',
                    'author' => 'Rob and Stephanie Levy',
                    'url' => 'https://www.flickr.com/photos/robandstephanielevy/2211270101/',
                    'license' => 'CC BY 2.0',
                    'license_url' => 'https://creativecommons.org/licenses/by/2.0/',
                ],
            ],
            'theme' => 'Forest rehabilitation',
            'headline' => null,
            'tint' => '#112016',
            'accent' => '#b2c09a',
        ],
        'INIKEA' => [
            'photo' => [
                'src' => 'images/areas/inikea-project',
                'widths' => [640, 960, 1280, 1920],
                'position' => '30% 60%',
                'credit' => [
                    'title' => 'Forest Rehabilitation Project of Sabah Foundation, sponsored by IKEA',
                    'author' => 'CEphoto, Uwe Aranas',
                    'url' => 'https://commons.wikimedia.org/wiki/File:MaliauBasin_Sabah_ForestRehabilitationProject-01.jpg',
                    'license' => 'CC BY-SA 3.0',
                    'license_url' => 'https://creativecommons.org/licenses/by-sa/3.0/',
                ],
            ],
            'theme' => 'Forest restoration',
            'headline' => null,
            'tint' => '#0e1c13',
            'accent' => '#e0b07e',
        ],
    ],

    'default' => [
        'theme' => 'Conservation area',
        'headline' => null,
        'tint' => '#0e1c13',
        'accent' => '#e0b07e',
    ],

];
