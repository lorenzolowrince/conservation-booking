<?php

namespace App\Services;

use App\Mail\SystemUpdateFailedMail;
use App\Models\ActivityLog;
use App\Models\SystemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The system's operating status, kept in the system_updates table so the
 * public site, the admin panel and the deploy script all read and write the
 * same state:
 *
 *   normal              no open update; everything works
 *   update_in_progress  a deployment is running (deploy/hostinger.sh)
 *   maintenance         a super admin has put the system into maintenance
 *   failed              a deployment failed; stays until it is verified
 *
 * Public booking is paused in every state except normal. Admin booking
 * changes are paused during an update and after a failure, but not during
 * manual maintenance, so staff can still take phone and walk-in bookings.
 *
 * While the deploy script has the whole site down (artisan down), the
 * pre-rendered page views/system/maintenance.blade.php is served without
 * booting the application at all.
 */
class SystemStatus
{
    public const NORMAL = 'normal';
    public const UPDATING = 'update_in_progress';
    public const MAINTENANCE = 'maintenance';
    public const FAILED = 'failed';

    public const LABELS = [
        self::NORMAL => 'Normal Operation',
        self::UPDATING => 'System Update in Progress',
        self::MAINTENANCE => 'System Maintenance',
        self::FAILED => 'Update Failed / Requires Attention',
    ];

    /** A deployment running longer than this is flagged on the status page. */
    public const STALE_AFTER_MINUTES = 30;

    private ?SystemUpdate $current = null;
    private bool $loaded = false;
    private bool $unreachable = false;

    /** The open update, if any: one in progress first, else an unresolved failure. */
    public function current(): ?SystemUpdate
    {
        if (! $this->loaded) {
            $this->loaded = true;
            try {
                $this->current = SystemUpdate::open()
                    ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [SystemUpdate::STATUS_IN_PROGRESS])
                    ->latest('id')
                    ->first();
            } catch (\Throwable $e) {
                // Database unreachable: booking cannot work either, so say so.
                Log::error('System status unavailable: ' . $e->getMessage());
                $this->unreachable = true;
            }
        }

        return $this->current;
    }

    public function state(): string
    {
        $update = $this->current();

        if ($this->unreachable) {
            return self::MAINTENANCE;
        }

        return match (true) {
            $update === null => self::NORMAL,
            $update->status === SystemUpdate::STATUS_FAILED => self::FAILED,
            $update->isDeployment() => self::UPDATING,
            default => self::MAINTENANCE,
        };
    }

    public function isNormal(): bool
    {
        return $this->state() === self::NORMAL;
    }

    public function blocksPublicBooking(): bool
    {
        return ! $this->isNormal();
    }

    public function blocksAdminBooking(): bool
    {
        return in_array($this->state(), [self::UPDATING, self::FAILED], true);
    }

    /**
     * What public visitors are told. A failure is shown as general
     * maintenance: no technical detail ever reaches the public.
     */
    public function publicNotice(): array
    {
        return self::noticeFor($this->state());
    }

    public static function noticeFor(string $state): array
    {
        return match ($state) {
            self::NORMAL => ['title' => null, 'message' => null],
            self::FAILED => [
                'title' => 'SYSTEM MAINTENANCE',
                'message' => 'Our booking and reservation system is temporarily unavailable while we carry out maintenance. Please try again later. We appreciate your patience and understanding.',
            ],
            default => [
                'title' => 'SYSTEM UPDATE IN PROGRESS',
                'message' => 'Our booking and reservation system is currently undergoing scheduled updates and maintenance. Some services may be temporarily unavailable. Please wait while we complete the update. We appreciate your patience and understanding.',
            ],
        };
    }

    /** For the polling endpoint: no internal detail. */
    public function publicPayload(): array
    {
        $state = $this->state();

        return [
            'state' => $state,
            'blocked' => $state !== self::NORMAL,
            'estimate' => $this->estimateText(),
        ] + self::noticeFor($state);
    }

    /** Time zone used when telling visitors the expected finishing time. */
    public const DISPLAY_TIMEZONE = 'Asia/Kuala_Lumpur';

    /**
     * The estimated completion time, in words, when one was given for the
     * running update or maintenance (never after a failure: there is no
     * honest estimate then). Null when there is none.
     */
    public function estimateText(): ?string
    {
        $update = $this->current();
        if (! $update || $update->status !== SystemUpdate::STATUS_IN_PROGRESS || ! $update->expected_end_at) {
            return null;
        }
        if ($update->expected_end_at->isPast()) {
            return 'This is taking a little longer than expected. Thank you for waiting.';
        }
        $at = $update->expected_end_at->copy()->timezone(self::DISPLAY_TIMEZONE);
        $day = $at->isSameDay(now()->timezone(self::DISPLAY_TIMEZONE)) ? '' : ' on ' . $at->format('j M');

        return 'Expected to be completed by about ' . $at->format('g:i a') . $day . ' (Malaysia time).';
    }

    // ---- changes ----------------------------------------------------------

    /**
     * Start a deployment. An earlier deployment still marked in progress
     * (the script was killed) is closed as interrupted.
     */
    public function startDeployment(string $label, ?string $reason = null, ?int $expectedMinutes = null): SystemUpdate
    {
        return DB::transaction(function () use ($label, $reason, $expectedMinutes) {
            SystemUpdate::where('status', SystemUpdate::STATUS_IN_PROGRESS)
                ->where('kind', SystemUpdate::KIND_DEPLOYMENT)
                ->update([
                    'status' => SystemUpdate::STATUS_FAILED,
                    'finished_at' => now(),
                    'outcome' => 'Interrupted: a new update was started before this one finished.',
                ]);

            $update = SystemUpdate::create([
                'kind' => SystemUpdate::KIND_DEPLOYMENT,
                'status' => SystemUpdate::STATUS_IN_PROGRESS,
                'reason' => $reason,
                'started_by_label' => $label,
                'started_at' => now(),
                'expected_end_at' => $expectedMinutes ? now()->addMinutes($expectedMinutes) : null,
            ]);

            ActivityLog::record(ActivityLog::ACTION_SYSTEM_UPDATE_STARTED, $update,
                "System update started by {$label}." . ($reason ? " {$reason}" : ''));

            return $this->remember($update);
        });
    }

    /**
     * Finish the running deployment. It passed its health checks, which also
     * verifies the system, so earlier unresolved failures are resolved too.
     */
    public function completeDeployment(string $outcome): ?SystemUpdate
    {
        return DB::transaction(function () use ($outcome) {
            $update = $this->runningDeployment();
            if (! $update) {
                return null;
            }

            $update->update([
                'status' => SystemUpdate::STATUS_COMPLETED,
                'finished_at' => now(),
                'outcome' => $outcome,
            ]);

            SystemUpdate::where('status', SystemUpdate::STATUS_FAILED)->whereNull('resolved_at')
                ->update([
                    'resolved_at' => now(),
                    'resolution_note' => "Resolved by update #{$update->id}, which passed its health checks.",
                ]);

            ActivityLog::record(ActivityLog::ACTION_SYSTEM_UPDATE_COMPLETED, $update,
                "System update completed and verified. {$outcome}");

            return $this->forget($update);
        });
    }

    /** Record that the running deployment failed and tell the admins. */
    public function failDeployment(string $outcome): SystemUpdate
    {
        $update = $this->runningDeployment() ?? SystemUpdate::create([
            'kind' => SystemUpdate::KIND_DEPLOYMENT,
            'status' => SystemUpdate::STATUS_IN_PROGRESS,
            'started_by_label' => 'Deploy script',
            'started_at' => now(),
        ]);

        $update->update([
            'status' => SystemUpdate::STATUS_FAILED,
            'finished_at' => now(),
            'outcome' => $outcome,
        ]);

        ActivityLog::record(ActivityLog::ACTION_SYSTEM_UPDATE_FAILED, $update,
            "System update failed: {$outcome}");

        Log::critical("System update #{$update->id} failed: {$outcome}");
        $this->notifyAdmins($update);

        return $this->remember($update);
    }

    public function startMaintenance(User $user, string $reason, ?int $expectedMinutes = null): SystemUpdate
    {
        $update = SystemUpdate::create([
            'kind' => SystemUpdate::KIND_MAINTENANCE,
            'status' => SystemUpdate::STATUS_IN_PROGRESS,
            'reason' => $reason,
            'started_by_id' => $user->id,
            'started_by_label' => $user->name,
            'started_at' => now(),
            'expected_end_at' => $expectedMinutes ? now()->addMinutes($expectedMinutes) : null,
        ]);

        ActivityLog::record(ActivityLog::ACTION_SYSTEM_MAINTENANCE_STARTED, $update,
            "Maintenance mode started by {$user->name}.", reason: $reason);

        return $this->remember($update);
    }

    public function endMaintenance(SystemUpdate $update, User $user, ?string $note = null): SystemUpdate
    {
        $update->update([
            'status' => SystemUpdate::STATUS_COMPLETED,
            'finished_at' => now(),
            'finished_by_id' => $user->id,
            'outcome' => $note ?: 'Maintenance ended.',
        ]);

        ActivityLog::record(ActivityLog::ACTION_SYSTEM_MAINTENANCE_ENDED, $update,
            "Maintenance mode ended by {$user->name}.", reason: $note);

        return $this->forget($update);
    }

    /**
     * An admin has checked the system after a failed or stuck update and
     * restores normal operation. Callers check the health first.
     */
    public function restore(SystemUpdate $update, User $user, string $note): SystemUpdate
    {
        $wasRunning = $update->status === SystemUpdate::STATUS_IN_PROGRESS;

        $update->update(array_filter([
            'status' => SystemUpdate::STATUS_FAILED,
            'finished_at' => $wasRunning ? now() : null,
            'outcome' => $wasRunning ? 'Did not finish (marked by an admin).' : null,
            'resolved_at' => now(),
            'resolved_by_id' => $user->id,
            'resolution_note' => $note,
        ], fn ($v) => $v !== null));

        ActivityLog::record(ActivityLog::ACTION_SYSTEM_RESTORED, $update,
            "Normal operation restored by {$user->name} after verifying the system.", reason: $note);

        return $this->forget($update);
    }

    // ---- health -----------------------------------------------------------

    /**
     * Checks run before normal operation is restored.
     *
     * @return array<string, array{ok: bool, detail: string}>
     */
    public function healthChecks(): array
    {
        $checks = [];

        try {
            DB::select('select 1');
            $checks['Database'] = ['ok' => true, 'detail' => 'Connected'];
        } catch (\Throwable $e) {
            $checks['Database'] = ['ok' => false, 'detail' => 'Cannot connect'];

            return $checks;
        }

        try {
            $migrator = app('migrator');
            $ran = $migrator->getRepository()->getRan();
            $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
            $pending = count(array_diff($files, $ran));
            $checks['Database migrations'] = $pending === 0
                ? ['ok' => true, 'detail' => 'Up to date']
                : ['ok' => false, 'detail' => "{$pending} not yet run"];
        } catch (\Throwable $e) {
            $checks['Database migrations'] = ['ok' => false, 'detail' => 'Cannot read migration status'];
        }

        try {
            \App\Models\Booking::query()->limit(1)->get(['id']);
            $checks['Booking records'] = ['ok' => true, 'detail' => 'Readable'];
        } catch (\Throwable $e) {
            $checks['Booking records'] = ['ok' => false, 'detail' => 'Cannot read bookings'];
        }

        $writable = is_writable(storage_path('framework')) && is_writable(storage_path('logs'));
        $checks['Storage'] = ['ok' => $writable, 'detail' => $writable ? 'Writable' : 'Not writable'];

        $checks['Site mode'] = app()->isDownForMaintenance()
            ? ['ok' => false, 'detail' => 'Site is fully down (artisan down)']
            : ['ok' => true, 'detail' => 'Serving requests'];

        return $checks;
    }

    public function healthy(?array $checks = null): bool
    {
        return collect($checks ?? $this->healthChecks())->every(fn ($c) => $c['ok']);
    }

    // ---- internals --------------------------------------------------------

    private function runningDeployment(): ?SystemUpdate
    {
        return SystemUpdate::where('kind', SystemUpdate::KIND_DEPLOYMENT)
            ->where('status', SystemUpdate::STATUS_IN_PROGRESS)
            ->latest('id')
            ->first();
    }

    private function notifyAdmins(SystemUpdate $update): void
    {
        $emails = User::whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])->pluck('email')->filter()->all();

        if (! $emails) {
            return;
        }

        try {
            Mail::to($emails)->send(new SystemUpdateFailedMail($update));
        } catch (\Throwable $e) {
            Log::error('Could not email admins about failed system update: ' . $e->getMessage());
        }
    }

    private function remember(SystemUpdate $update): SystemUpdate
    {
        $this->loaded = false;

        return $update;
    }

    private function forget(SystemUpdate $update): SystemUpdate
    {
        $this->loaded = false;
        $this->current = null;

        return $update;
    }
}
