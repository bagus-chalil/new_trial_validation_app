<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('users:deactivate-inactive {--days= : Inactivity threshold in days (default config accounts.inactive_days)} {--dry-run : Only list the accounts that would be deactivated}')]
#[Description('Deactivates active accounts with no login and no activity for N days (default 30). Admin and Super Admin are skipped. Reversible from Admin > Users.')]
class DeactivateInactiveUsers extends Command
{
    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('accounts.inactive_days'));
        if ($days < 1) {
            $this->error('--days must be at least 1.');

            return self::FAILURE;
        }

        $cutoff = Carbon::now()->subDays($days);

        // Latest sign of life per user: any logged action or login, an admin
        // switching the account back on, or a live session; created_at is the floor.
        $logs = ActivityLog::query()->whereNotNull('user_id')
            ->selectRaw('user_id, MAX(created_at) AS last_at')->groupBy('user_id')->pluck('last_at', 'user_id');
        $reactivated = ActivityLog::query()->where('module', 'USER')->where('action', 'REACTIVATE')
            ->selectRaw('record_id, MAX(created_at) AS last_at')->groupBy('record_id')->pluck('last_at', 'record_id');
        $sessions = Schema::hasTable('sessions')
            ? DB::table('sessions')->whereNotNull('user_id')->selectRaw('user_id, MAX(last_activity) AS last_at')->groupBy('user_id')->pluck('last_at', 'user_id')
            : collect();

        $count = 0;
        User::query()->where('is_active', 1)->whereNull('deleted_at')->each(function (User $user) use ($cutoff, $logs, $reactivated, $sessions, &$count) {
            if ($user->isAdmin() || $user->isSuperAdmin()) {
                return;
            }

            $candidates = array_filter([
                $user->created_at ? Carbon::parse($user->created_at) : null,
                isset($logs[$user->id]) ? Carbon::parse($logs[$user->id]) : null,
                isset($reactivated[(string) $user->id]) ? Carbon::parse($reactivated[(string) $user->id]) : null,
                isset($sessions[$user->id]) ? Carbon::createFromTimestamp((int) $sessions[$user->id]) : null,
            ]);
            $last = $candidates === [] ? null : max($candidates);

            if ($last !== null && $last->greaterThanOrEqualTo($cutoff)) {
                return;
            }

            $this->line(($this->option('dry-run') ? 'Would deactivate' : 'Deactivated')." {$user->email} (last activity ".($last?->toDateString() ?? 'never').')');
            $count++;

            if ($this->option('dry-run')) {
                return;
            }

            $user->is_active = false;
            $user->save();

            ActivityLog::create([
                'user_id' => null,
                'user_name' => 'System',
                'user_role' => 'System',
                'action' => 'AUTO_DEACTIVATE',
                'module' => 'USER',
                'record_id' => (string) $user->id,
                'record_label' => $user->email,
                'new_data' => json_encode(['last_activity' => $last?->toDateTimeString(), 'inactive_days' => (int) $cutoff->diffInDays(Carbon::now())]),
            ]);
        });

        $this->line(($this->option('dry-run') ? 'Would deactivate ' : 'Deactivated ')."{$count} inactive account(s) (no activity since {$cutoff->toDateString()}).");

        return self::SUCCESS;
    }
}
