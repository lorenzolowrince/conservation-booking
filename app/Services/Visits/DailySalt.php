<?php

namespace App\Services\Visits;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A random salt for each (Malaysian) day, used to tell visitors apart within
 * that day only. When a new day's salt is made, every older salt is deleted,
 * so a visitor hash can never be matched to another day or traced back to an
 * IP address, not even by us.
 */
class DailySalt
{
    public function forToday(): string
    {
        $date = Carbon::now(config('visits.timezone'))->toDateString();

        $salt = DB::table('site_salts')->where('date', $date)->value('salt');
        if ($salt) {
            return $salt;
        }

        DB::table('site_salts')->insertOrIgnore(['date' => $date, 'salt' => bin2hex(random_bytes(32)), 'created_at' => now()]);
        DB::table('site_salts')->where('date', '<', $date)->delete();

        // Another request may have made it first: always use the stored one.
        return DB::table('site_salts')->where('date', $date)->value('salt');
    }
}
