<?php

namespace App\Analytics\Reports;

/** Names and flags for the two-letter country and continent codes stored with visits. */
final class Places
{
    public const CONTINENTS = [
        'AF' => 'Africa',
        'AN' => 'Antarctica',
        'AS' => 'Asia',
        'EU' => 'Europe',
        'NA' => 'North America',
        'OC' => 'Oceania',
        'SA' => 'South America',
    ];

    public static function country(?string $code): string
    {
        if ($code === null || ! preg_match('/^[A-Z]{2}$/', $code)) {
            return 'Unknown';
        }
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, 'en');
            if ($name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    public static function continent(?string $code): string
    {
        return self::CONTINENTS[$code] ?? 'Unknown';
    }

    /** URL of the country's flag image (public/analytics/flags), or null if there is none. */
    public static function flag(?string $code): ?string
    {
        if ($code === null || ! preg_match('/^[A-Z]{2}$/', $code)) {
            return null;
        }
        $file = strtolower($code).'.svg';

        return is_file(public_path('analytics/flags/'.$file)) ? asset('analytics/flags/'.$file) : null;
    }
}
