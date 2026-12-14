<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * One shared read-only account that any employee can use to look at the
 * Trial Validation process (Viewer role: cannot create, edit, review,
 * approve or sign anything).
 *
 * Run on purpose, never as part of DatabaseSeeder:
 *   php artisan db:seed --class=ViewerAccountSeeder
 *
 * Settings (all optional, from .env):
 *   VIEWER_ACCOUNT_EMAIL     default viewer@cosmax.com
 *   VIEWER_ACCOUNT_NAME      default "Viewer Trial Validation"
 *   VIEWER_ACCOUNT_PASSWORD  when empty on first run, a random password is
 *                            generated and printed once.
 *
 * Idempotent: re-running keeps the account a Viewer and active. The password
 * is only changed when VIEWER_ACCOUNT_PASSWORD is set.
 */
class ViewerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) env('VIEWER_ACCOUNT_EMAIL', 'viewer@cosmax.com');
        $name = (string) env('VIEWER_ACCOUNT_NAME', 'Viewer Trial Validation');
        $configured = (string) env('VIEWER_ACCOUNT_PASSWORD', '');

        $user = User::where('email', $email)->first();
        $isNew = $user === null;
        $generated = null;

        $user ??= new User(['email' => $email]);
        $user->name = $name;
        $user->email = $email;
        // `role` is shared with the legacy app; `app_role` is what this app reads first.
        $user->role = 'Viewer';
        $user->app_role = 'Viewer';

        // password_hash, is_active, deleted_* are not mass-assignable on purpose.
        if ($isNew || $configured !== '') {
            $password = $configured !== '' ? $configured : ($generated = Str::password(14, symbols: false));
            $user->password_hash = Hash::make($password);
        }

        $user->is_active = true;
        $user->deleted_at = null;
        $user->deleted_by = null;
        $user->save();

        $this->command?->info(($isNew ? 'Created' : 'Updated')." read-only account {$email} (role Viewer).");
        if ($generated !== null) {
            $this->command?->warn("Generated password (shown once, store it safely): {$generated}");
        }
    }
}
