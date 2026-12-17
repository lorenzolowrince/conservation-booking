<?php

namespace App\Analytics\Tracking;

/**
 * Custom event properties are for categories and counts, never personal or
 * payment data. Anything that looks like it is dropped before it is stored.
 */
class PropertySanitiser
{
    private const SENSITIVE_KEY = '/e-?mail|phone|mobile|^tel$|password|passwd|pwd|card|cvv|cvc|iban|account_?(no|num)|passport|nric|ic_?no|'
        .'identity|address|postcode|zip|token|secret|cookie|^(first_?|last_?|full_?|user_?|guest_?|customer_?)?name$|^dob$|birth/i';

    /** @return array<string, string|int|float|bool>|null */
    public static function clean(mixed $properties, int $max): ?array
    {
        if (! is_array($properties) || $properties === [] || array_is_list($properties)) {
            return null;
        }

        $clean = [];
        foreach ($properties as $key => $value) {
            if (count($clean) >= $max) {
                break;
            }
            if (! is_string($key) || ! preg_match('/^[A-Za-z][A-Za-z0-9_]{0,39}$/', $key) || preg_match(self::SENSITIVE_KEY, $key)) {
                continue;
            }
            if (is_bool($value) || is_int($value) || (is_float($value) && is_finite($value))) {
                $clean[$key] = $value;

                continue;
            }
            if (! is_string($value)) {
                continue;
            }
            $value = trim(mb_substr($value, 0, 200));
            if ($value === '' || self::looksPersonal($value)) {
                continue;
            }
            $clean[$key] = $value;
        }

        return $clean ?: null;
    }

    public static function looksPersonal(string $value): bool
    {
        // An email address.
        if (preg_match('/[^\s@]+@[^\s@]+\.[^\s@]+/', $value)) {
            return true;
        }

        // A run of digits (with spaces, dashes, dots or brackets) long enough to
        // be a phone, card or identity number. Dates like 2026-12-17 are kept.
        foreach (preg_split('/[^\d\s\-().+\/]+/', $value) as $chunk) {
            $digits = preg_replace('/\D/', '', $chunk);
            if (strlen($digits) >= 9 && ! preg_match('/^\s*\d{4}-\d{2}-\d{2}\s*$/', $chunk)) {
                return true;
            }
        }

        return false;
    }
}
