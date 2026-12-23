<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemUpdate;
use App\Services\PreLaunch;
use App\Services\SystemStatus;
use Illuminate\Http\Request;

/**
 * Admin › System Status: current status, health checks, history, and (Super
 * Admin only) maintenance controls. Deployments are recorded by
 * deploy/hostinger.sh through `php artisan system:update`.
 */
class SystemStatusController extends Controller
{
    public function index(SystemStatus $status, PreLaunch $preLaunch)
    {
        $current = $status->current();
        $state = $status->state();
        $checks = $status->healthChecks();
        $stale = $current
            && $current->status === SystemUpdate::STATUS_IN_PROGRESS
            && $current->isDeployment()
            && $current->started_at->lt(now()->subMinutes(SystemStatus::STALE_AFTER_MINUTES));

        $history = SystemUpdate::with(['startedBy', 'finishedBy', 'resolvedBy'])->latest('id')->limit(50)->get();

        return view('admin.system-status.index', compact('current', 'state', 'checks', 'stale', 'history', 'preLaunch'));
    }

    public function startMaintenance(Request $request, SystemStatus $status)
    {
        $data = $request->validate([
            'reason' => 'required|string|max:255',
            'expected_minutes' => 'nullable|integer|min:5|max:4320',
        ]);

        if (! $status->isNormal()) {
            return back()->with('error', 'The system is not in normal operation. Finish the current update or maintenance first.');
        }

        $status->startMaintenance($request->user(), $data['reason'], $data['expected_minutes'] ?? null);

        return back()->with('success', 'Maintenance mode is on. Public booking is paused; staff can still create bookings.');
    }

    public function endMaintenance(Request $request, SystemStatus $status)
    {
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        $current = $status->current();

        if (! $current || $current->kind !== SystemUpdate::KIND_MAINTENANCE || $current->status !== SystemUpdate::STATUS_IN_PROGRESS) {
            return back()->with('error', 'Maintenance mode is not on.');
        }

        $checks = $status->healthChecks();
        if (! $status->healthy($checks)) {
            return back()->with('error', 'Health checks failed, so maintenance mode stays on: ' . $this->failures($checks));
        }

        $status->endMaintenance($current, $request->user(), $data['note'] ?? null);

        return back()->with('success', 'Maintenance mode is off. Normal operation restored.');
    }

    /** After a failed or stuck update: verify the system and restore normal operation. */
    public function restore(Request $request, SystemStatus $status)
    {
        $data = $request->validate([
            'note' => 'required|string|max:500',
            'confirm' => 'accepted',
        ], ['confirm.accepted' => 'Tick the box to confirm you have checked the system.']);

        $current = $status->current();
        if (! $current || ! $current->isDeployment()) {
            return back()->with('error', 'There is no failed or running update to resolve.');
        }

        $checks = $status->healthChecks();
        if (! $status->healthy($checks)) {
            return back()->with('error', 'Health checks failed, so normal operation was not restored: ' . $this->failures($checks));
        }

        $status->restore($current, $request->user(), $data['note']);

        return back()->with('success', 'System verified. Normal operation restored.');
    }

    /** Turn pre-launch mode on (online booking closed to the public), or change its message. */
    public function enablePreLaunch(Request $request, PreLaunch $preLaunch)
    {
        $data = $request->validate(['message' => 'required|string|max:500']);
        $wasOn = $preLaunch->isOn();

        $preLaunch->enable($request->user(), $data['message']);

        return back()->with('success', $wasOn
            ? 'Pre-launch message updated.'
            : 'Pre-launch mode is on. The public cannot book online and sees the "opening soon" notice. Staff can still take bookings.');
    }

    /** Launch: open online booking to the public. */
    public function disablePreLaunch(Request $request, PreLaunch $preLaunch)
    {
        if (! $preLaunch->isOn()) {
            return back()->with('error', 'Pre-launch mode is not on.');
        }

        $preLaunch->disable($request->user());

        return back()->with('success', 'Pre-launch mode is off. Online booking is open to the public.');
    }

    private function failures(array $checks): string
    {
        return collect($checks)->reject(fn ($c) => $c['ok'])->map(fn ($c, $name) => "{$name} ({$c['detail']})")->implode(', ');
    }
}
