<?php

namespace App\Modules\Audit\Listeners;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;

/**
 * Records sign-in activity. Submitted credentials are never stored: a failed attempt
 * keeps only the matched account (if any) and request context, because people
 * sometimes type a password into the email field.
 */
class AuthAuditSubscriber
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $event) => AuditLog::record('auth.login', $this->user($event->user), metadata: ['remember' => $event->remember]));
        $events->listen(Failed::class, fn (Failed $event) => AuditLog::record('auth.failed', $this->user($event->user)));
        $events->listen(Lockout::class, fn () => AuditLog::record('auth.lockout'));
        $events->listen(Logout::class, fn (Logout $event) => AuditLog::record('auth.logout', $this->user($event->user)));
        $events->listen(PasswordReset::class, fn (PasswordReset $event) => AuditLog::record('auth.password_reset', $this->user($event->user)));
        $events->listen(OtherDeviceLogout::class, fn (OtherDeviceLogout $event) => AuditLog::record('auth.other_sessions_signed_out', $this->user($event->user)));
    }

    private function user(?Authenticatable $user): ?User
    {
        return $user instanceof User ? $user : null;
    }
}
