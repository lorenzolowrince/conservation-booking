<?php

namespace App\Support;

/**
 * Ringgit amounts as exact whole cents, so half-up rounding behaves as in
 * Excel (no binary-float surprises such as 379.575 -> 379.57).
 */
final class Money
{
    /** Validation rules for a rate entered by an admin: number, >= 0, at most 2 decimals. */
    public const RULES = ['numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'];

    /** Money as shown to people: "RM 1,234.00". */
    public static function rm($value): string
    {
        return 'RM ' . number_format(self::cents($value) / 100, 2);
    }

    public static function cents($value): int
    {
        return (int) round((float) $value * 100);
    }

    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Normalise user input ("56", "56.5") to the stored 2-decimal form ("56.00", "56.50"). */
    public static function normalize($value): ?string
    {
        return $value === null || $value === '' ? null : self::format(self::cents($value));
    }

    /** $cents x $pct / 100, rounded half-up to whole cents. $pct may have 2 decimals. */
    public static function percentOf(int $cents, $pct): int
    {
        return self::divideHalfUp($cents * (int) round((float) $pct * 100), 10000);
    }

    /** Value increased (or decreased) by $pct percent, rounded half-up to 2 decimals. */
    public static function increase($value, $pct): string
    {
        $cents = self::cents($value);

        return self::format($cents + self::percentOf($cents, $pct));
    }

    /** Integer division rounding half away from zero. */
    public static function divideHalfUp(int $value, int $divisor): int
    {
        $q = intdiv(abs($value) * 2 + $divisor, $divisor * 2);

        return $value < 0 ? -$q : $q;
    }
}
