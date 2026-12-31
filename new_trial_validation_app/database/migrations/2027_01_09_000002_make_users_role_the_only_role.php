<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One role per account. Until now `role` (read by the legacy app) and
 * `app_role` (read by this app) could differ, so a screen showed one and the
 * rights followed the other. The legacy app is closed, so `role` takes the
 * value that already decided the rights, in generic words:
 *
 *   Manager QAC / Team Leader / Part Leader ...  -> Manager
 *   PRNI / RNI / PRD / PI / QAC used as a role   -> Reviewer (same rights; the
 *                                                   team is kept in review_unit)
 *
 * `app_role` stays as a copy (see User::booted()), so rolling the code back is
 * safe. The old values are kept in activity_logs (module USER, UNIFY_ROLE).
 */
return new class extends Migration
{
    private const GENERIC = [
        'Manager QAC' => 'Manager',
        'Team Leader' => 'Manager',
        'Part Leader' => 'Manager',
        'Team Leader QA' => 'Manager',
        'Team Leader Production' => 'Manager',
        'PRNI' => 'Reviewer',
        'RNI' => 'Reviewer',
        'PRD' => 'Reviewer',
        'PROD' => 'Reviewer',
        'PI' => 'Reviewer',
        'PIE' => 'Reviewer',
        'QAC' => 'Reviewer',
    ];

    public function up(): void
    {
        DB::table('users')->orderBy('id')->get(['id', 'email', 'role', 'app_role'])->each(function (object $user): void {
            $effective = trim((string) $user->app_role) ?: trim((string) $user->role);
            $role = self::GENERIC[$effective] ?? $effective;

            if ($role === $user->role && $role === $user->app_role) {
                return;
            }

            DB::table('users')->where('id', $user->id)->update(['role' => $role, 'app_role' => $role]);

            if ($role !== $user->role && Schema::hasTable('activity_logs')) {
                DB::table('activity_logs')->insert([
                    'user_name' => 'System',
                    'user_role' => 'System',
                    'action' => 'UNIFY_ROLE',
                    'module' => 'USER',
                    'record_id' => (string) $user->id,
                    'record_label' => $user->email,
                    'old_data' => json_encode(['role' => $user->role, 'app_role' => $user->app_role]),
                    'new_data' => json_encode(['role' => $role]),
                    'created_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // The effective role did not change; the old spellings are in activity_logs.
    }
};
