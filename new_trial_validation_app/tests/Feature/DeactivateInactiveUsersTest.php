<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Carbon;

function accountCreatedDaysAgo(string $email, string $role, int $days): User
{
    $user = User::factory()->create(['email' => $email, 'role' => $role]);
    DB::table('users')->where('id', $user->id)->update(['created_at' => Carbon::now()->subDays($days)]);

    return $user->refresh();
}

test('an account with no login or activity for 30 days is deactivated and logged', function () {
    $stale = accountCreatedDaysAgo('stale@local.test', 'Staff', 90);

    $this->artisan('users:deactivate-inactive')->assertSuccessful();

    expect($stale->refresh()->is_active)->toBeFalse();
    expect(ActivityLog::where('action', 'AUTO_DEACTIVATE')->where('record_id', (string) $stale->id)->exists())->toBeTrue();
});

test('a recent login or action keeps the account active, but an old login does not', function () {
    $recent = accountCreatedDaysAgo('recent@local.test', 'Staff', 90);
    $old = accountCreatedDaysAgo('old@local.test', 'Staff', 90);
    ActivityLog::create(['user_id' => $recent->id, 'action' => 'LOGIN', 'module' => 'AUTH']);
    ActivityLog::create(['user_id' => $old->id, 'action' => 'LOGIN', 'module' => 'AUTH']);
    ActivityLog::where('user_id', $old->id)->update(['created_at' => Carbon::now()->subDays(45)]);

    $this->artisan('users:deactivate-inactive')->assertSuccessful();

    expect($recent->refresh()->is_active)->toBeTrue();
    expect($old->refresh()->is_active)->toBeFalse();
});

test('a new account, admins and a reactivated account are not deactivated', function () {
    $new = accountCreatedDaysAgo('new@local.test', 'Staff', 3);
    $admin = accountCreatedDaysAgo('admin2@local.test', 'Admin', 400);
    $back = accountCreatedDaysAgo('back@local.test', 'Staff', 400);
    ActivityLog::create(['user_id' => $admin->id, 'action' => 'REACTIVATE', 'module' => 'USER', 'record_id' => (string) $back->id]);

    $this->artisan('users:deactivate-inactive')->assertSuccessful();

    expect($new->refresh()->is_active)->toBeTrue();
    expect($admin->refresh()->is_active)->toBeTrue();
    expect($back->refresh()->is_active)->toBeTrue();
});

test('dry run changes nothing', function () {
    $stale = accountCreatedDaysAgo('dry@local.test', 'Staff', 90);

    $this->artisan('users:deactivate-inactive --dry-run')->assertSuccessful();

    expect($stale->refresh()->is_active)->toBeTrue();
});

test('logging in writes a LOGIN row', function () {
    $user = User::factory()->create(['email' => 'login@local.test']);

    $this->actingAs($user);
    event(new Login('web', $user, false));

    expect(ActivityLog::where('user_id', $user->id)->where('action', 'LOGIN')->exists())->toBeTrue();
});
