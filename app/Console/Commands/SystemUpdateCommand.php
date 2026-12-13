<?php

namespace App\Console\Commands;

use App\Services\SystemStatus;
use Illuminate\Console\Command;

/**
 * Used by deploy/hostinger.sh to record a system update so the public site
 * and the admin panel show it:
 *
 *   system:update start  --note="Deploying abc1234"   before the update
 *   system:update health                              exit 1 if a check fails
 *   system:update finish --note="Deployed abc1234"    after the health checks pass
 *   system:update fail   --note="Failed during: migrate"
 *   system:update status
 */
class SystemUpdateCommand extends Command
{
    protected $signature = 'system:update
        {action : start, finish, fail, health or status}
        {--by=Deploy script : Who is running the update}
        {--note= : Reason (start) or outcome (finish, fail)}
        {--eta= : Expected length of the update in minutes (start), shown to visitors}';

    protected $description = 'Record the start, end or failure of a system update, or run the health checks';

    public function handle(SystemStatus $status): int
    {
        $note = (string) $this->option('note');

        switch ($this->argument('action')) {
            case 'start':
                $eta = (int) $this->option('eta');
                $update = $status->startDeployment((string) $this->option('by'), $note ?: null, $eta > 0 ? min($eta, 24 * 60) : null);
                $this->info("System update #{$update->id} started. Public booking is paused.");

                return self::SUCCESS;

            case 'finish':
                $checks = $status->healthChecks();
                $this->printChecks($checks);
                if (! $status->healthy($checks)) {
                    $this->error('Health checks failed: the update stays open. Fix the problem, or record it with system:update fail.');

                    return self::FAILURE;
                }
                $update = $status->completeDeployment($note ?: 'Completed.');
                $this->info($update ? "System update #{$update->id} completed. Normal operation restored." : 'No update was running.');

                return self::SUCCESS;

            case 'fail':
                $update = $status->failDeployment($note ?: 'Failed.');
                $this->warn("System update #{$update->id} recorded as failed. Public booking stays paused until an admin verifies the system.");

                return self::SUCCESS;

            case 'health':
                $checks = $status->healthChecks();
                $this->printChecks($checks);

                return $status->healthy($checks) ? self::SUCCESS : self::FAILURE;

            case 'status':
                $this->line(SystemStatus::LABELS[$status->state()]);
                if ($update = $status->current()) {
                    $this->line("#{$update->id} {$update->kindLabel()}, started {$update->started_at} by {$update->started_by_label}" . ($update->outcome ? ": {$update->outcome}" : ''));
                }

                return self::SUCCESS;
        }

        $this->error('Unknown action. Use start, finish, fail, health or status.');

        return self::INVALID;
    }

    private function printChecks(array $checks): void
    {
        foreach ($checks as $name => $check) {
            $this->line(sprintf('  [%s] %s: %s', $check['ok'] ? 'ok' : 'FAIL', $name, $check['detail']));
        }
    }
}
