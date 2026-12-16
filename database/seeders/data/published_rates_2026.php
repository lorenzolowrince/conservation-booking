<?php

/*
 * Published per-person package prices, before 8% SST, from the area rate cards
 * (docs/visitor-rates.md, "Published prices"):
 *   - Maliau Basin Conservation Area, Malaysian and Non-Malaysian Rate,
 *     valid until 31 March 2027 (Centre Package - Maliau Basin Studies Centre).
 *   - Imbak Canyon Studies Centre, Malaysian (Appendix 2) and Non Malaysian
 *     (Appendix 1) Rate, 1 February 2026 to 31 March 2027.
 *
 * Prices are [single, twin, child 7-12]; null where the card has none. Rooms
 * priced per person in a dormitory or camp ground have one price, stored as
 * "single" (sold per person, no twin sharing or child price).
 *
 * The Maliau cards add tourism tax of RM10 per room per night for
 * non-Malaysians; the Imbak cards do not mention it ('tourism_tax' => false).
 * Maliau's trekking packages (priced by group size) are not here: they are
 * shown on the Maliau page and booked by enquiry (config/area_terms.php).
 */
return [
    'MBCA' => [
        'tourism_tax' => true,
        // code => [name, single?, twin?]
        'rooms' => [
            'MASTER' => ['Master Room (Chalet)', true, true],
            'DELUXE' => ['Deluxe Room (Chalet)', true, true],
            'DLX_RH' => ['Deluxe Resthouse', true, true],
            'STD_RH' => ['Standard Resthouse', true, true],
            'HOSTEL' => ['Hostel (dormitory, per person)', true, false],
            'BELIAN' => ['Belian Camping Ground (own meals, per person)', true, false],
        ],
        'prices' => [
            'LOCAL' => [
                'MASTER' => ['3D2N' => [2050, 1530, 650], '4D3N' => [3070, 2290, 970], '5D4N' => [4080, 3040, 1290]],
                'DELUXE' => ['3D2N' => [1800, 1400, 650], '4D3N' => [2680, 2100, 970], '5D4N' => [3570, 2790, 1290]],
                'DLX_RH' => ['3D2N' => [1460, 1240, 650], '4D3N' => [2190, 1850, 970], '5D4N' => [2910, 2450, 1290]],
                'STD_RH' => ['3D2N' => [1410, 1210, 650], '4D3N' => [2110, 1810, 970], '5D4N' => [2810, 2400, 1290]],
                'HOSTEL' => ['3D2N' => [1150, null, null], '4D3N' => [1710, null, null], '5D4N' => [2280, null, null]],
                'BELIAN' => ['3D2N' => [667, null, null], '4D3N' => [956, null, null], '5D4N' => [1245, null, null]],
            ],
            'INTL' => [
                'MASTER' => ['3D2N' => [2450, 1780, 870], '4D3N' => [3660, 2650, 1310], '5D4N' => [4870, 3520, 1740]],
                'DELUXE' => ['3D2N' => [2110, 1610, 870], '4D3N' => [3150, 2400, 1310], '5D4N' => [4200, 3190, 1740]],
                'DLX_RH' => ['3D2N' => [1850, 1480, 870], '4D3N' => [2760, 2200, 1310], '5D4N' => [3670, 2930, 1740]],
                'STD_RH' => ['3D2N' => [1760, 1430, 870], '4D3N' => [2620, 2130, 1310], '5D4N' => [3480, 2830, 1740]],
                'HOSTEL' => ['3D2N' => [1360, null, null], '4D3N' => [2020, null, null], '5D4N' => [2680, null, null]],
                'BELIAN' => ['3D2N' => [740, null, null], '4D3N' => [1050, null, null], '5D4N' => [1360, null, null]],
            ],
        ],
        // code => [name, Malaysian, non-Malaysian, unit, min pax, max pax, min days]
        'add_ons' => [
            'NIGHT_DRIVE' => ['Night Drive (max 7 km per trip)', 60, 60, 'pax', 3, null, null],
            'NIGHT_WALK' => ['Night Walk (1 hour)', 60, 60, 'pax', 3, null, null],
        ],
    ],

    'ICCA' => [
        'tourism_tax' => false,
        'rooms' => [
            'MASTER' => ['Master Room (Family House)', true, true],
            'SINGLE_FH' => ['Single Room (Family House)', true, true],
            'DLX_RH' => ['Deluxe Resthouse', true, true],
            'STD_RH' => ['Standard Resthouse', true, true],
            'ANNEX' => ['Annex Room (per person)', true, false],
            'HOSTEL' => ['Hostel (dormitory, per person)', true, false],
            'CAMP' => ['Camping Ground (own meals, per person)', true, false],
        ],
        'prices' => [
            'LOCAL' => [
                'MASTER' => ['3D2N' => [2080, 1700, 930], '4D3N' => [2950, 2380, 1250], '5D4N' => [3820, 3070, 1570]],
                'SINGLE_FH' => ['3D2N' => [2040, 1680, 930], '4D3N' => [2900, 2360, 1250], '5D4N' => [3750, 3030, 1570]],
                'DLX_RH' => ['3D2N' => [1780, 1550, 930], '4D3N' => [2500, 2160, 1250], '5D4N' => [3220, 2770, 1570]],
                'STD_RH' => ['3D2N' => [1730, 1530, 930], '4D3N' => [2430, 2120, 1250], '5D4N' => [3120, 2720, 1570]],
                'ANNEX' => ['3D2N' => [1650, null, null], '4D3N' => [2310, null, null], '5D4N' => [2970, null, null]],
                'HOSTEL' => ['3D2N' => [1460, null, null], '4D3N' => [2030, null, null], '5D4N' => [2590, null, null]],
                'CAMP' => ['3D2N' => [982, null, null], '4D3N' => [1271, null, null], '5D4N' => [1560, null, null]],
            ],
            'INTL' => [
                'MASTER' => ['3D2N' => [2820, 2130, 1190], '4D3N' => [4040, 3010, 1640], '5D4N' => [5260, 3890, 2080]],
                'SINGLE_FH' => ['3D2N' => [2460, 1960, 1190], '4D3N' => [3500, 2750, 1640], '5D4N' => [4540, 3540, 2080]],
                'DLX_RH' => ['3D2N' => [2200, 1820, 1190], '4D3N' => [3110, 2550, 1640], '5D4N' => [4020, 3270, 2080]],
                'STD_RH' => ['3D2N' => [2100, 1780, 1190], '4D3N' => [2970, 2480, 1640], '5D4N' => [3830, 3180, 2080]],
                'ANNEX' => ['3D2N' => [1910, null, null], '4D3N' => [2680, null, null], '5D4N' => [3450, null, null]],
                'HOSTEL' => ['3D2N' => [1700, null, null], '4D3N' => [2370, null, null], '5D4N' => [3030, null, null]],
                'CAMP' => ['3D2N' => [1082, null, null], '4D3N' => [1392, null, null], '5D4N' => [1701, null, null]],
            ],
        ],
        'add_ons' => [
            'NIGHT_DRIVE' => ['Night Drive', 60, 60, 'pax', 3, null, null],
            'NIGHT_WALK' => ['Night Walk', 60, 60, 'pax', 3, null, null],
            'PRIVATE_RANGER' => ['Private Ranger (per day, for the group)', 250, 250, 'day', 2, null, 2],
            'PRIV_4WD' => ['Private 4WD Transfer, return Kg Imbak – ICSC (max 4 guests)', 700, 700, 'trip', null, 4, null],
        ],
    ],
];
