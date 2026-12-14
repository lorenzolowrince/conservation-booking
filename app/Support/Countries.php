<?php

namespace App\Support;

/** Country names by ISO 3166 code, from the ICU data in PHP's intl extension. */
class Countries
{
    public const MALAYSIA = 'MY';

    /** Malaysian states and federal territories. */
    public const MALAYSIAN_STATES = [
        'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Penang', 'Perak', 'Perlis',
        'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'Kuala Lumpur', 'Labuan', 'Putrajaya',
    ];

    /** Nationalities on the booking form => the country most guests of it live in. */
    public const NATIONALITY_COUNTRY = [
        'Malaysian' => 'MY', 'Singaporean' => 'SG', 'Australian' => 'AU',
        'British' => 'GB', 'American' => 'US', 'Japanese' => 'JP',
    ];

    /** Region codes in ICU that are not countries. */
    private const NOT_COUNTRIES = ['EU', 'EZ', 'UN', 'QO', 'XA', 'XB', 'ZZ'];

    private static ?array $all = null;

    /** code => name, sorted by name, Malaysia first. */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $out = [];
        $bundle = class_exists(\ResourceBundle::class) ? \ResourceBundle::create('en', 'ICUDATA-region') : null;
        if ($bundle && $bundle['Countries']) {
            foreach ($bundle['Countries'] as $code => $name) {
                if (preg_match('/^[A-Z]{2}$/', (string) $code) && ! in_array($code, self::NOT_COUNTRIES, true)) {
                    $out[$code] = $name;
                }
            }
        }
        if ($out === []) { // no intl: the countries the form knows nationalities for
            $out = ['MY' => 'Malaysia', 'SG' => 'Singapore', 'AU' => 'Australia', 'GB' => 'United Kingdom', 'US' => 'United States', 'JP' => 'Japan'];
        }

        asort($out, SORT_STRING | SORT_FLAG_CASE);

        return self::$all = [self::MALAYSIA => $out[self::MALAYSIA] ?? 'Malaysia'] + $out;
    }

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::all()[$code] ?? $code);
    }
}
