<?php

namespace App\Services\Visits;

use MaxMind\Db\Reader;
use Throwable;

/**
 * The country of an IP address, from DB-IP's "IP to Country Lite" database
 * (downloaded by `php artisan visits:geo-update`). The IP address is used
 * only for this lookup and is never stored. Without the database file,
 * every lookup returns null (country not known). From the removed analytics
 * module, reduced to the country.
 */
class GeoLookup
{
    private ?Reader $reader = null;

    private bool $opened = false;

    public function __construct(private readonly string $path)
    {
    }

    /** Two-letter ISO country code, or null. */
    public function country(?string $ip): ?string
    {
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        try {
            $record = $this->reader()?->get($ip);
        } catch (Throwable) {
            return null;
        }

        $country = strtoupper((string) data_get($record, 'country.iso_code'));

        return preg_match('/^[A-Z]{2}$/', $country) ? $country : null;
    }

    public function available(): bool
    {
        return $this->reader() !== null;
    }

    /** English name for a country code ("Unknown" when there is none). */
    public static function name(?string $code): string
    {
        if ($code === null || ! preg_match('/^[A-Z]{2}$/', $code)) {
            return 'Unknown';
        }
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-' . $code, 'en');
            if ($name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    private function reader(): ?Reader
    {
        if (! $this->opened) {
            $this->opened = true;
            try {
                $this->reader = is_file($this->path) ? new Reader($this->path) : null;
            } catch (Throwable) {
                $this->reader = null;
            }
        }

        return $this->reader;
    }
}
