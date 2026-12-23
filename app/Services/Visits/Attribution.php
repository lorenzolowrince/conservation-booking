<?php

namespace App\Services\Visits;

use App\Models\Booking;
use App\Models\SiteVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * How a guest found the website, for their public booking
 * (docs/website-visits.md, phase 3).
 *
 * Today's visits from the same browser are found the same way the counter
 * tells visitors apart (today's salt, IP address, user agent). The last one
 * that did not come in directly wins, as in most analytics tools: someone
 * who found us on Google and came back later by typing the address is
 * credited to Google. Only the channel, referring site and campaign are
 * copied to the booking; the booking is never linked to the visit record,
 * so no browsing history is tied to a named guest. Nothing is found when
 * the visit was not counted (Global Privacy Control, Do Not Track, staff).
 */
class Attribution
{
    /** @return array{visit_channel: string, visit_referrer: ?string, visit_campaign: ?string}|null */
    public function find(Request $request): ?array
    {
        $date = Carbon::now(config('visits.timezone'))->toDateString();
        $salt = DB::table('site_salts')->where('date', $date)->value('salt');
        if (! $salt) {
            return null;
        }

        $hash = hash('sha256', $salt . '|' . $request->ip() . '|' . $request->userAgent());
        $since = Carbon::parse($date, config('visits.timezone'))->utc();
        $visits = SiteVisit::query()
            ->where('visitor_hash', $hash)
            ->where('started_at', '>=', $since)
            ->orderByDesc('started_at')->orderByDesc('id')
            ->get(['channel', 'referrer_domain', 'utm_source', 'utm_campaign']);

        $visit = $visits->first(fn ($v) => $v->channel !== 'direct') ?? $visits->first();
        if (! $visit) {
            return null;
        }

        return [
            'visit_channel' => $visit->channel,
            'visit_referrer' => $visit->referrer_domain,
            'visit_campaign' => $visit->utm_campaign ?? $visit->utm_source,
        ];
    }

    /** Copy it onto a new public booking. Never stops a booking from being made. */
    public function record(Booking $booking, Request $request): void
    {
        try {
            if ($found = $this->find($request)) {
                $booking->forceFill($found)->saveQuietly();
            }
        } catch (\Throwable $e) {
            Log::warning('Could not record how booking ' . $booking->booking_ref . ' found the website: ' . $e->getMessage());
        }
    }
}
