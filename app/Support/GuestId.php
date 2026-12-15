<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Reading a guest's identity document (docs/customised-tours.md).
 *
 * A MyKad / MyKid number is YYMMDD-PB-###G: the date of birth, a place of
 * birth code, and a serial whose last digit is odd for a male and even for a
 * female. A passport number holds no personal details, so passport holders
 * give their date of birth and gender themselves.
 */
class GuestId
{
    /** Place of birth codes that are never issued. */
    private const UNUSED_PLACE_CODES = [0, 17, 18, 19, 20, 69, 70, 73, 80, 81, 94, 95, 96, 97];

    /**
     * The date of birth and gender in a MyKad / MyKid number, or null when it
     * is not a valid one. $today decides the century (a birth date is never
     * in the future).
     *
     * @return array{number: string, dob: Carbon, gender: string}|null
     */
    public static function myKad(?string $number, ?Carbon $today = null): ?array
    {
        $digits = preg_replace('/[\s-]/', '', (string) $number);
        if (! preg_match('/^\d{12}$/', $digits)) {
            return null;
        }
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        [$yy, $mm, $dd] = [(int) substr($digits, 0, 2), (int) substr($digits, 2, 2), (int) substr($digits, 4, 2)];
        $year = 2000 + $yy > $today->year ? 1900 + $yy : 2000 + $yy;
        if (! checkdate($mm, $dd, $year) || in_array((int) substr($digits, 6, 2), self::UNUSED_PLACE_CODES, true)) {
            return null;
        }
        $dob = Carbon::create($year, $mm, $dd)->startOfDay();
        if ($dob->gt($today)) {
            return null;
        }

        return [
            'number' => substr($digits, 0, 6).'-'.substr($digits, 6, 2).'-'.substr($digits, 8),
            'dob' => $dob,
            'gender' => ((int) substr($digits, -1)) % 2 === 1 ? 'M' : 'F',
        ];
    }

    /** Age in whole years on a date. */
    public static function ageOn(Carbon $dob, Carbon $on): int
    {
        return $dob->greaterThan($on) ? 0 : $dob->diff($on)->y;
    }

    /** A passport number as stored: letters and digits only, upper case. */
    public static function passport(?string $number): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $number));
    }
}
