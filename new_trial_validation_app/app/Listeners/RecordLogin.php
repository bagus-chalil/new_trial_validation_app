<?php

namespace App\Listeners;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Request;

/**
 * Writes a LOGIN row to the shared activity_logs table (same shape the legacy
 * app writes) so "last login" exists for the inactive-account job. An admin
 * starting/ending impersonation is not a real login of that account.
 */
class RecordLogin
{
    public function handle(Login $event): void
    {
        $user = $event->user;
        if (! $user instanceof User || Request::routeIs('admin.users.impersonate', 'admin.impersonate.leave')) {
            return;
        }

        try {
            ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_role' => $user->role,
                'action' => 'LOGIN',
                'module' => 'AUTH',
                'record_id' => (string) $user->id,
                'record_label' => $user->email,
                'ip_address' => Request::ip(),
                'user_agent' => substr((string) Request::userAgent(), 0, 255),
            ]);
        } catch (\Throwable) {
            // Never block a login because the audit row failed.
        }
    }
}
