<?php

namespace App\Listeners;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * Writes sign-ins, sign-outs and failed sign-ins to the audit log.
 */
class RecordAuthenticationEvents
{
    public function login(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        User::whereKey($event->user->getKey())->update(['last_login_at' => now()]);

        ActivityLog::record(ActivityLog::ACTION_AUTH_LOGIN, $event->user,
            "{$event->user->email} signed in".($event->remember ? ' (remember me).' : '.'),
            actor: $event->user);
    }

    public function logout(Logout $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        ActivityLog::record(ActivityLog::ACTION_AUTH_LOGOUT, $event->user,
            "{$event->user->email} signed out.", actor: $event->user);
    }

    public function failed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');
        $user = $event->user instanceof User ? $event->user : null;

        // The typed email is recorded (never the password) so repeated
        // attempts against one account are visible.
        ActivityLog::record(ActivityLog::ACTION_AUTH_FAILED, $user,
            'Failed sign-in for '.($email !== '' ? mb_substr($email, 0, 120) : 'an empty email').'.',
            actor: $user);
    }
}
