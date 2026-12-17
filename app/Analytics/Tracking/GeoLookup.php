<?php

namespace App\Analytics\Tracking;

use MaxMind\Db\Reader;
use Throwable;

/**
 * Country and continent for an IP address, from the DB-IP "IP to Country
 * Lite" database file (downloaded by `php artisan analytics:geo-update`).
 * The IP address is only used for this lookup; it is never stored.
 * With no database file, every lookup returns null (country unknown).
 */
class GeoLookup
{
    private ?Reader $reader = null;

    private bool $opened = false;

    public function __construct(private readonly string $path) {}

    /** @return array{country: string, continent: ?string}|null */
    public function lookup(?string $ip): ?array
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
        if (! preg_match('/^[A-Z]{2}$/', $country)) {
            return null;
        }
        $continent = strtoupper((string) data_get($record, 'continent.code'));

        return ['country' => $country, 'continent' => preg_match('/^[A-Z]{2}$/', $continent) ? $continent : null];
    }

    public function available(): bool
    {
        return $this->reader() !== null;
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
