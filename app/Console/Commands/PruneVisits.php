<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deletes website visits (and their page views) older than
 * config('visits.keep_months'), and any salt older than today in case no
 * visit has come in yet today to delete it. Runs every night.
 * See docs/website-visits.md.
 */
class PruneVisits extends Command
{
    protected $signature = 'visits:prune';

    protected $description = 'Delete website visit data older than the retention period';

    public function handle(): int
    {
        $cutoff = Carbon::now(config('visits.timezone'))->startOfDay()->subMonthsNoOverflow((int) config('visits.keep_months'))->utc();

        $visits = 0;
        $views = 0;
        // In batches, so the database is never locked for long.
        do {
            $ids = DB::table('site_visits')->where('started_at', '<', $cutoff)->orderBy('id')->limit(2000)->pluck('id');
            if ($ids->isNotEmpty()) {
                $views += DB::table('site_page_views')->whereIn('visit_id', $ids)->delete();
                $visits += DB::table('site_visits')->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === 2000);

        $today = Carbon::now(config('visits.timezone'))->toDateString();
        $salts = DB::table('site_salts')->where('date', '<', $today)->delete();

        $this->info("Deleted {$visits} visit(s) and {$views} page view(s) from before " . $cutoff->toDateString() . ", and {$salts} old salt(s).");

        return self::SUCCESS;
    }
}
