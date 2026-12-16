<?php

/*
|--------------------------------------------------------------------------
| Area booking terms, policies and filming fees
|--------------------------------------------------------------------------
| Shown on the public area pages, the guest payment page and the Filming &
| Photography page. From the area rate cards (Maliau Basin Malaysian and
| Non-Malaysian Rate 2026, valid until 31 March 2027) and "Procedures and
| guidelines to conduct filming" (DVMC, MBMC, ICMC). Update here when the
| cards change.
|
| policies   Area code => list of policy keys below that apply there.
| trekking   Maliau "Lost World of Sabah" trekking prices by group size,
|            before 8% SST: booked by enquiry, not online.
*/

$na = null;

return [
    'policies' => [
        'MBCA' => ['payment', 'booking', 'insurance'],
        'ICCA' => ['payment'],
        'DVCA' => ['payment'],
    ],

    'payment' => [
        'title' => 'Payment and cancellation policy',
        'points' => [
            'A 50% non-refundable and non-transferable deposit of the total is due within 7 days of booking.',
            'Full payment is due 30 days before arrival. If it is not received, rooms for the booking may be released without notice.',
            'Cancellation more than 21 days before check-in: a 12% administration fee is charged.',
            'Cancellation 21 days before check-in: 50% refund.',
            'Cancellation 14 days before check-in: 25% refund.',
            'Cancellation less than 7 days before check-in, or no-show: no refund.',
            'Bank transfer charges are paid by the sender, and any exchange-rate difference is the sender\'s risk.',
            'Please send a copy of the remittance advice as proof of payment before the due date.',
        ],
    ],

    'booking' => [
        'title' => 'Booking rules',
        'points' => [
            'Bookings must be made and confirmed at least 14 days before check-in. Later bookings depend on availability and may not be accepted if they cannot be arranged in time.',
            'A confirmed route or itinerary cannot be changed at the last minute. Changes must be made at least 10 days before check-in and depend on route availability.',
            'Visitors using a DSLR camera fill in the Camera/Photography Declaration Form and pay RM100 per camera (personal use) on registration.',
            'Using a drone needs approval from the Secretariat Unit (damai.secretariat@gmail.com).',
            'Pictures or videos taken with a DSLR camera or drone and published for commercial purposes without the Secretariat Unit\'s approval may lead to legal action.',
        ],
    ],

    'insurance' => [
        'title' => 'Insurance for trekking packages',
        'points' => [
            'International visitors with a valid Malaysian work permit, and local visitors, must buy the Local Domestic Insurance Coverage.',
            'International visitors are encouraged to buy personal insurance in their own country.',
            'All guests on trekking packages must have insurance covering injury during trekking and helicopter evacuation.',
        ],
    ],

    'trekking' => [
        'MBCA' => [
            'title' => 'Trekking package: Lost World of Sabah',
            'includes' => 'Conservation fee, non-DSLR camera fee, trekking charges, accommodation, full-board meals and guided jungle trekking.',
            'note' => 'Per person, by group size, before 8% SST (non-Malaysians also pay tourism tax of RM10 per room per night where applicable). Transport not included. Trekking packages are booked by enquiry.',
            'rooms' => ['Master Room (Chalet) + camps', 'Deluxe Room (Chalet) + camps', 'Deluxe Resthouse + camps', 'Standard Resthouse + camps', 'Hostel + camps', 'Belian + camps'],
            // market => stay => [group size 1..6 => one price per room column]; null = not offered
            'prices' => [
                'Malaysian' => [
                    '4D3N' => [
                        [2990, 2870, 2700, 2680, 2540, 2500], [2100, 2040, 1960, 1940, 1910, 1870], [$na, 1900, 1780, 1770, 1700, 1660],
                        [$na, 1720, 1640, 1630, 1600, 1550], [$na, $na, 1600, 1590, 1530, 1490], [$na, $na, 1540, 1520, 1490, 1450],
                    ],
                    '5D4N' => [
                        [3800, 3670, 3500, 3480, 3350, 3300], [2700, 2630, 2550, 2540, 2510, 2460], [$na, 2420, 2310, 2290, 2230, 2180],
                        [$na, 2210, 2130, 2120, 2090, 2040], [$na, $na, 2070, 2050, 2000, 1960], [$na, $na, 1990, 1980, 1950, 1900],
                    ],
                    '6D5N' => [
                        [4770, 4640, 4310, 4260, 4000, 3910], [3200, 3200, 3030, 3010, 2950, 2860], [$na, 2980, 2760, 2730, 2600, 2510],
                        [$na, 2670, 2510, 2480, 2420, 2330], [$na, $na, 2450, 2420, 2320, 2230], [$na, $na, 2330, 2310, 2250, 2160],
                    ],
                ],
                'Non-Malaysian' => [
                    '4D3N' => [
                        [3710, 3540, 3410, 3370, 3170, 3090], [2750, 2660, 2600, 2570, 2540, 2460], [$na, 2540, 2450, 2420, 2330, 2250],
                        [$na, 2350, 2280, 2260, 2220, 2140], [$na, $na, 2260, 2230, 2160, 2080], [$na, $na, 2180, 2150, 2120, 2040],
                    ],
                    '5D4N' => [
                        [5130, 4610, 4470, 4430, 4230, 4150], [3600, 3510, 3450, 3420, 3390, 3310], [$na, 3320, 3230, 3200, 3110, 3030],
                        [$na, 3090, 3030, 3000, 2970, 2890], [$na, $na, 2980, 2950, 2880, 2800], [$na, $na, 2890, 2860, 2830, 2750],
                    ],
                    '6D5N' => [
                        [6100, 5770, 5500, 5410, 5010, 4850], [4380, 4210, 4080, 4030, 3960, 3800], [$na, 4030, 3860, 3790, 3610, 3450],
                        [$na, 3690, 3560, 3510, 3440, 3280], [$na, $na, 3530, 3470, 3330, 3170], [$na, $na, 3380, 3330, 3260, 3100],
                    ],
                ],
            ],
        ],
    ],

    // Filming and professional photography (all areas below); page: /filming-photography
    'filming' => [
        'areas' => ['DVCA', 'MBCA', 'ICCA', 'TRCA', 'SCCA', 'INFAPRO', 'INIKEA'],
        'committees' => [
            ['Danum Valley Management Committee (DVMC)', 'Danum Valley, Taliwas River, Silam Coast Conservation Area and the INFAPRO project site'],
            ['Maliau Basin Management Committee (MBMC)', 'Maliau Basin and the INIKEA project site / SUAS / RIL area'],
            ['Imbak Canyon Management Committee (ICMC)', 'Imbak Canyon Conservation Area'],
        ],
        'secretariat' => [
            'address' => 'Conservation & Environmental Management Division, Level 12, Menara Tun Mustapha, Likas Bay, P.O. Box 11201, Kota Kinabalu, Sabah',
            'phone' => '088-326559',
            'email' => 'damai.secretariat@gmail.com',
        ],
        'permits' => [
            ['Central Agency Committee of Application for Filming and Performance by Foreign Artistes (PUSPAL), Ministry of Communication & Multimedia Malaysia', 'All foreign film companies and organisations must have PUSPAL approval.'],
            ['Department of Survey & Mapping Malaysia (JUPEM)', 'Needed if aerial filming is involved.'],
            ['Sabah Chief Minister\'s Department, State\'s Internal Affair and Research Office', 'Needed for all filming in the State of Sabah.'],
        ],
        // [particular, local fee, foreign fee]
        'fees' => [
            ['Photography, commercial / professional use / events (per unit)', 'RM 100', 'RM 1,000'],
            ['Photography, non-commercial (per unit)', 'RM 5', 'RM 10'],
            ['Video camera, commercial (portable)', 'RM 100', 'RM 1,000'],
            ['Video camera, personal use (portable)', 'RM 10', 'RM 100'],
            ['Commercial film for cinema or television drama', 'RM 10,000 per film', 'RM 100,000 per film, or a royalty fee by negotiation'],
            ['Documentary film', 'RM 5,000 per film + RM 500 refundable deposit', 'RM 50,000 per film + RM 5,000 refundable deposit'],
            ['Advertisement', 'RM 1,000 per advertisement', 'RM 5,000 per advertisement'],
            ['Tourism promotion', 'RM 1,000 per film', 'RM 5,000 per film'],
        ],
        'notes' => [
            'Foreign film companies and organisations must have a local (Malaysian) counterpart, who helps apply for the permits below.',
            'A copy of each permit must be sent to the Secretary of the management committee before any filming or photoshoot.',
            'Applicants must send a letter requesting permission to the Secretary of the management committee for the area.',
            'Applications are decided at management committee meetings, so apply well ahead. Ask the Secretariat for the current submission deadlines.',
            'The filming deposit is refunded when two copies of the edited film are sent to the Secretary.',
            'Copies of photographs and videos must be sent to the Secretary (not needed for personal use).',
            'Non-commercial photographers complete a Declaration Form.',
        ],
        'effective' => 'Fees with effect from 1 January 2020.',
    ],
];
