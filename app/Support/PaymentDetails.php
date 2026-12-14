<?php

namespace App\Support;

/**
 * The payment details guests see (config/payment.php), in one place for the
 * booking pages, the upload page and the emails.
 */
final class PaymentDetails
{
    public static function bankName(): string
    {
        return trim((string) config('payment.bank_name'));
    }

    public static function accountName(): string
    {
        return trim((string) config('payment.account_name'));
    }

    public static function accountNumber(): string
    {
        return trim((string) config('payment.account_number'));
    }

    public static function hasBank(): bool
    {
        return self::bankName() !== '' && self::accountNumber() !== '';
    }

    /** Public URL of the DuitNow QR image, or null when no image is in place. */
    public static function qrUrl(): ?string
    {
        $path = ltrim((string) config('payment.qr_image'), '/');

        return $path !== '' && is_file(public_path($path)) ? asset($path) : null;
    }

    public static function qrPayee(): string
    {
        return trim((string) config('payment.qr_payee')) ?: self::accountName();
    }

    /** True when guests can be told how to pay (bank details or the QR). */
    public static function configured(): bool
    {
        return self::hasBank() || self::qrUrl() !== null;
    }

    /** wa.me link with a pre-filled message, or null when no number is set. */
    public static function whatsappUrl(string $text): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) config('payment.whatsapp'));
        if ($digits === '') {
            return null;
        }
        // A Malaysian number written locally (012...) needs the country code.
        if (str_starts_with($digits, '0')) {
            $digits = '6' . $digits;
        }

        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($text);
    }

    public static function whatsappDisplay(): string
    {
        return trim((string) config('payment.whatsapp'));
    }
}
