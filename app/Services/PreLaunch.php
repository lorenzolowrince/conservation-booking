<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Pre-launch mode: the website is public, but online booking has not opened
 * yet. While it is on, the public booking form and its endpoints are closed
 * (on the server: EnsureBookingOpen), every public page shows an "opening
 * soon" banner, and visitors are pointed to the reservations team. Staff who
 * can use the admin panel still see the form, so they can test it.
 *
 * Unlike maintenance (SystemStatus), this is a long-lived setting switched by
 * a Super Admin, not an outage: enquiries, complaints, Track Booking and
 * Upload Receipt stay open. Kept in app_settings under KEY.
 */
class PreLaunch
{
    public const KEY = 'site.prelaunch';

    public const DEFAULT_MESSAGE = 'Our website is getting ready. Online booking will open soon. To book now, please contact our reservations team.';

    private ?array $settings = null;

    public function settings(): array
    {
        if ($this->settings === null) {
            $saved = rescue(fn () => (array) AppSetting::get(self::KEY, []), [], function (\Throwable $e) {
                Log::error('Pre-launch setting unavailable: ' . $e->getMessage());
            });
            $this->settings = $saved + ['enabled' => false, 'message' => null, 'since' => null, 'by' => null];
        }

        return $this->settings;
    }

    public function isOn(): bool
    {
        return (bool) $this->settings()['enabled'];
    }

    public function message(): string
    {
        return $this->settings()['message'] ?: self::DEFAULT_MESSAGE;
    }

    /** Staff can still open the booking form while it is closed to the public. */
    public function bypasses(?User $user): bool
    {
        return (bool) $user?->canAccessAdminPanel();
    }

    public function blocksPublicBooking(?User $user): bool
    {
        return $this->isOn() && ! $this->bypasses($user);
    }

    /** Turn pre-launch mode on, or change its message while it is on. */
    public function enable(User $user, string $message): void
    {
        $wasOn = $this->isOn();
        $message = trim($message) ?: self::DEFAULT_MESSAGE;

        AppSetting::put(self::KEY, [
            'enabled' => true,
            'message' => $message,
            'since' => $wasOn ? $this->settings()['since'] : now()->toIso8601String(),
            'by' => $wasOn ? $this->settings()['by'] : $user->name,
        ], $user->id);

        ActivityLog::record(
            $wasOn ? ActivityLog::ACTION_PRELAUNCH_UPDATED : ActivityLog::ACTION_PRELAUNCH_ON,
            null,
            $wasOn ? "Pre-launch message changed by {$user->name}." : "Pre-launch mode turned on by {$user->name}: online booking closed to the public.",
            changes: ['message' => $message],
        );

        $this->settings = null;
    }

    public function disable(User $user): void
    {
        AppSetting::put(self::KEY, ['enabled' => false, 'message' => $this->settings()['message']], $user->id);

        ActivityLog::record(ActivityLog::ACTION_PRELAUNCH_OFF, null,
            "Pre-launch mode turned off by {$user->name}: online booking is open to the public.");

        $this->settings = null;
    }
}
