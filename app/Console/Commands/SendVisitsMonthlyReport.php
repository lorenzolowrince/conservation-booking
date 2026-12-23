<?php

namespace App\Console\Commands;

use App\Mail\VisitsMonthlyReportMail;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\Visits\Period;
use App\Services\Visits\Report;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails last month's website visit figures to the people chosen on
 * Admin › Website Visits (app setting visits.monthly_report). Runs on the
 * 1st of each month. Recipients who can no longer see Website Visits are
 * skipped. See docs/website-visits.md.
 */
class SendVisitsMonthlyReport extends Command
{
    public const SETTING = 'visits.monthly_report';

    protected $signature = 'visits:monthly-report';

    protected $description = "Email last month's website visit figures to the chosen recipients";

    public function handle(): int
    {
        $ids = (array) (AppSetting::get(self::SETTING, [])['recipients'] ?? []);
        $users = User::whereIn('id', $ids ?: [0])->get()->filter(fn (User $u) => $u->email && $u->is_active !== false && $u->can('visits.view'));

        if ($users->isEmpty()) {
            $this->info('No recipients chosen: nothing sent.');

            return self::SUCCESS;
        }

        $report = new Report(Period::fromRequest(new Request(['period' => 'lastmonth']), config('visits.timezone')));
        $mail = new VisitsMonthlyReportMail($report);

        foreach ($users as $user) {
            try {
                Mail::to($user->email)->send(clone $mail);
            } catch (\Throwable $e) {
                Log::error("Website visits monthly report not sent to user #{$user->id}: " . $e->getMessage());
            }
        }

        $this->info('Sent to ' . $users->count() . ' recipient(s).');

        return self::SUCCESS;
    }
}
