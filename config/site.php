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

    /*
    | Borneo Refugia Adventure Sdn. Bhd. (short name NeoGia): the company facts shown in
    | "NeoGia at a Glance" (homepage, About) and the offices (Contact, footer).
    */
    'company' => [
        'name' => 'Borneo Refugia Adventure Sdn. Bhd.',
        'short' => 'NeoGia',
        // Website content brief (2026-12-15): footer description and focus areas.
        'description' => 'NeoGia is a conservation-driven company dedicated to safeguarding Sabah’s natural heritage through biodiversity conservation, forest restoration and sustainable nature-based experiences.',
        'focus_areas' => [
            ['leaf', 'Biodiversity Conservation'],
            ['refresh', 'Forest Restoration'],
            ['sun', 'Nature-Based Experiences'],
            ['bank', 'Sustainable Conservation Financing'],
            ['users', 'Community Empowerment'],
            ['globe', 'Environmental Stewardship'],
        ],
        'glance' => [
            ['icon' => 'calendar', 'value' => '2015', 'label' => 'Established',
                'text' => 'A Sabah-based tourism operator with experience in eco-tourism and conservation-related activities.'],
            ['icon' => 'shield', 'value' => '100%', 'label' => 'Owned by Yayasan Sabah',
                'text' => 'A wholly-owned company of Yayasan Sabah.'],
            ['icon' => 'location', 'value' => '2', 'label' => 'Operating offices',
                'text' => 'Headquarters in Kota Kinabalu and a branch office in Lahad Datu, Sabah.'],
            ['icon' => 'globe', 'value' => 'Sabah', 'label' => 'Inbound tour operator',
                'text' => 'Specialising in eco-tourism, rainforest adventures and conservation-related tourism.'],
        ],
        'offices' => [
            ['label' => 'Headquarters', 'city' => 'Kota Kinabalu, Sabah'],
            ['label' => 'Branch office', 'city' => 'Lahad Datu, Sabah'],
        ],
    ],

    /*
    | "Explore Our Destinations". The first gets the wide feature row; set
    | 'flagship' => true on one to give it the Flagship badge. Every other
    | active conservation area or restoration project is added automatically
    | after the ones listed here (in the areas' sort order), and destinations
    | with no area come last. List an area here only to set its order or text.
    | area      Slug of a conservation area: "Discover More" opens its page
    |           and its cover photo is used.
    | page      Destinations with no area get their own page at
    |           /destinations/{key}, built from `about`, `highlights` and `visit`.
    | image     Photo for a destination with no area: a path under public/
    |           (e.g. images/destinations/community-based-tourism.webp). Until one is set
    |           the card shows a plain panel in `tint`/`accent`.
    | enquiry   Enquiry type preselected by the card's enquiry button.
    */
    'destinations' => [
        'danum-valley' => [
            'name' => 'Danum Valley',
            'theme' => 'Rainforest exploration',
            'area' => 'danum-valley',
            'enquiry' => 'conservation_trip',
        ],
        'maliau-basin' => [
            'name' => 'Maliau Basin',
            'theme' => 'Untouched wilderness',
            'area' => 'maliau-basin',
            'enquiry' => 'conservation_trip',
        ],
        'imbak-canyon' => [
            'name' => 'Imbak Canyon',
            'theme' => 'Rainforest canyon',
            'area' => 'imbak-canyon',
            'enquiry' => 'conservation_trip',
        ],
        'community-based-tourism' => [
            'name' => 'Community-Based Tourism',
            'theme' => 'Local communities',
            'location' => 'Across Sabah',
            'summary' => 'Experience the everyday life, food and traditions of local communities across Sabah.',
            'area' => null,
            'image' => null,
            'tint' => '#3a2a1c',
            'accent' => '#e0b07e',
            'enquiry' => 'community',
            'about' => [
                "Sabah's communities live alongside its forests, rivers and coast. Community-based tourism lets you share in that life: local food, traditions, crafts and the knowledge passed down through generations.",
                'NeoGia arranges these experiences around your interests and travel plans, so that your visit also benefits the communities you meet.',
            ],
            'highlights' => [
                'Local food and traditions',
                'Village life and crafts',
                'Experiences that benefit the host communities',
                'Combine with a rainforest or conservation-area trip',
            ],
            'visit' => [
                'Tell us your dates, group size and interests in an enquiry, and our team will suggest a programme.',
            ],
        ],
    ],

    /* "Our Services & Capabilities": corporate and institutional visitors. */
    'services' => [
        ['icon' => 'globe', 'title' => 'Inbound Tour Operations', 'enquiry' => 'tour_package',
            'text' => 'Organising tourism experiences and packages for local and international visitors.'],
        ['icon' => 'leaf', 'title' => 'Eco-Tourism Management', 'enquiry' => 'tour_package',
            'text' => 'Developing and providing nature-based tourism experiences.'],
        ['icon' => 'shield', 'title' => 'Conservation-Related Activities', 'enquiry' => 'conservation_trip',
            'text' => "Supporting tourism activities associated with Sabah's conservation areas."],
        ['icon' => 'academic', 'title' => 'Research & Educational Collaboration', 'enquiry' => 'collaboration',
            'text' => 'Rainforest and conservation-related activities in collaboration with educational and research institutions.'],
        ['icon' => 'users', 'title' => 'Community-Based Tourism', 'enquiry' => 'community',
            'text' => 'Facilitating meaningful tourism experiences with local communities.'],
        ['icon' => 'truck', 'title' => 'Transportation Services', 'enquiry' => 'transport',
            'text' => 'Transportation from Lahad Datu to Danum Valley, Sandakan, Tawau, Semporna and other destinations.',
            'routes' => ['Danum Valley', 'Sandakan', 'Tawau', 'Semporna', 'Other destinations']],
    ],

    /* The enquiry form's "Type of Enquiry" options: key => label. */
    'enquiry_types' => [
        'tour_package' => 'Tourism package',
        'conservation_trip' => 'Conservation area or restoration project trip',
        'community' => 'Community-based tourism experience',
        'transport' => 'Transportation arrangement',
        'collaboration' => 'Corporate or research collaboration',
        'general' => 'General enquiry',
    ],

    /*
    | Who is emailed about a new enquiry: active Super Admins and Administrators
    | with the enquiries.edit permission, plus these addresses (comma-separated
    | ENQUIRY_NOTIFY_EMAIL in .env, e.g. a shared reservations mailbox).
    */
    'enquiry_notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('ENQUIRY_NOTIFY_EMAIL', ''))))),

    /*
    | Extra addresses told about every new complaint (docs/grievances.md), besides
    | the Super Admins and the Administrators who can manage it. Comma-separated
    | GRIEVANCE_NOTIFY_EMAIL in .env; when unset, ENQUIRY_NOTIFY_EMAIL is used.
    */
    'grievance_notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('GRIEVANCE_NOTIFY_EMAIL', env('ENQUIRY_NOTIFY_EMAIL', '')))))),
];
