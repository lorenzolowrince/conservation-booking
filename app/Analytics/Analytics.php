<?php

namespace App\Analytics;

use App\Analytics\Models\Website;

/** Helpers for this site's own tracking. */
class Analytics
{
    /** The tracking ID of this site (the website marked is_own_site), if it is active. Looked up once per request. */
    public static function ownTrackingId(): ?string
    {
        return once(fn () => config('analytics.enabled')
            ? rescue(fn () => Website::query()->receiving()->where('is_own_site', true)->value('tracking_id'), null, false)
            : null);
    }

    /** Should this page view of this site be tracked? Staff browsing their own site are left out. */
    public static function shouldTrackOwnSite(): bool
    {
        return ! (auth()->user()?->isStaff() ?? false) && self::ownTrackingId() !== null;
    }
}
