<?php

namespace App\Services\Visits;

use App\Models\AppSetting;
use App\Models\SiteVisit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The visitor total shown in the public footer (docs/website-visits.md).
 *
 * Same "visitors" as Admin > Website Visits: the visitor code changes every
 * day, so this is the sum of each day's visitors. Bots and staff are never
 * counted. Cached for one minute, so the total is recounted at most once a minute however busy the site is.
 */
class PublicCounter
{
    public const SETTING = 'visits.public_counter';

    private const CACHE_KEY = 'visits.public_counter.total';

    public static function enabled(): bool
    {
        return (bool) (AppSetting::get(self::SETTING, [])['enabled'] ?? true);
    }

    /** @return array{total:int, since:Carbon}|null null when switched off or nothing counted yet. */
    public static function figures(): ?array
    {
        try {
            if (! self::enabled()) {
                return null;
            }

            $data = Cache::remember(self::CACHE_KEY, now()->addMinute(), fn () => [
                'total' => (int) SiteVisit::query()->distinct()->count('visitor_hash'),
                'since' => SiteVisit::min('started_at'),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null; // never break a public page over a counter
        }

        if (! $data['total'] || ! $data['since']) {
            return null;
        }

        return ['total' => $data['total'], 'since' => Carbon::parse($data['since'])->timezone(config('visits.timezone'))];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
