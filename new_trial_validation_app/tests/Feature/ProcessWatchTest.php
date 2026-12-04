<?php

use App\Models\AiLesson;
use App\Models\Trial;
use App\Models\TrialReview;
use App\Models\User;
use App\Services\Validation\ProcessWatch;
use App\Services\Validation\QualityOverview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 * Proactive process watch: advisory list of trials waiting longer than the learned P90 for their stage.
 * Read-only: nothing is notified, nothing changes status.
 */

beforeEach(function () {
    // IPC unreachable: the overview must still render and never read the developer's real ipc_system.
    config(['database.connections.ipc_system' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/ipc.sqlite', 'prefix' => '']]);
    DB::purge('ipc_system');
});

function watchLesson(string $metric, string $scope, float $typical, float $slow, string $kind = AiLesson::KIND_STEP_DURATION): void
{
    AiLesson::create([
        'kind' => $kind,
        'scope_key' => $metric.'|'.$scope,
        'payload' => ['metric' => $metric, 'scope' => $scope, 'typical_hours' => $typical, 'slow_hours' => $slow, 'n' => 12],
        'sample_size' => 12, 'confidence' => 'sedang', 'status' => 'active', 'version' => 1, 'learned_at' => Carbon::now(),
    ]);
}

function watchTrial(string $code, string $status, string $submittedHoursAgo, array $pendingDepartments = []): Trial
{
    $trial = Trial::create([
        'trial_code' => $code, 'product_name' => 'Watch '.$code, 'product_type' => 'Tube',
        'progress_status' => $status, 'current_step' => 'Review', 'revision_no' => 0, 'created_by' => 'owner@local.test',
    ]);
    DB::table('activity_logs')->insert([
        'action' => 'SUBMIT_REVIEW', 'module' => 'TRIAL', 'record_id' => (string) $trial->id,
        'created_at' => Carbon::now()->subHours((int) $submittedHoursAgo)->toDateTimeString(),
    ]);
    foreach ($pendingDepartments as $department) {
        TrialReview::create(['trial_id' => $trial->id, 'department' => $department, 'review_round' => 1, 'status' => 'Pending']);
    }

    return $trial;
}

function watchAdmin(): User
{
    return User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
}

test('a review that has waited past the learned slow threshold is listed, a fresh one is not', function () {
    watchLesson('review', 'QAC', 6, 24);
    $slow = watchTrial('TRIAL-20260101-000000-WS01', 'In Review', '72', ['QAC']);
    watchTrial('TRIAL-20260101-000000-WS02', 'In Review', '2', ['QAC']);

    $watch = app(ProcessWatch::class)->build(watchAdmin());

    expect($watch['baseline'])->toBeTrue()
        ->and($watch['total'])->toBe(1)
        ->and($watch['items'][0])->toMatchArray([
            'trial_id' => $slow->id, 'trial_code' => 'TRIAL-20260101-000000-WS01',
            'stage' => 'review', 'department' => 'QAC', 'waited_hours' => 72, 'slow_hours' => 24.0, 'typical_hours' => 6.0,
        ]);
});

test('the most overdue department is reported and ready-for-approval uses the approval baseline', function () {
    watchLesson('review', 'QAC', 6, 24);
    watchLesson('review', 'RNI', 6, 200);
    watchLesson('approval', 'all', 24, 48);
    watchTrial('TRIAL-20260101-000000-WS03', 'In Review', '72', ['QAC', 'RNI']);
    watchTrial('TRIAL-20260101-000000-WS04', 'Ready for Approval', '100');

    $items = collect(app(ProcessWatch::class)->build(watchAdmin())['items'])->keyBy('trial_code');

    expect($items['TRIAL-20260101-000000-WS03']['department'])->toBe('QAC')
        ->and($items['TRIAL-20260101-000000-WS04']['stage'])->toBe('approval')
        ->and($items['TRIAL-20260101-000000-WS04']['department'])->toBeNull();
});

test('without a learned baseline it reports nothing instead of guessing', function () {
    watchTrial('TRIAL-20260101-000000-WS05', 'In Review', '500', ['QAC']);

    expect(app(ProcessWatch::class)->build(watchAdmin()))->toBe(['baseline' => false, 'total' => 0, 'items' => [], 'stalled' => ['total' => 0, 'items' => []]]);
});

test('a revoked lesson is not a baseline and a trial without a submit time is skipped', function () {
    watchLesson('review', 'QAC', 6, 24);
    AiLesson::query()->update(['status' => 'revoked']);
    watchTrial('TRIAL-20260101-000000-WS06', 'In Review', '500', ['QAC']);
    expect(app(ProcessWatch::class)->build(watchAdmin())['baseline'])->toBeFalse();

    AiLesson::query()->update(['status' => 'active']);
    $legacy = Trial::create([
        'trial_code' => 'TRIAL-20260101-000000-WS07', 'product_name' => 'Legacy', 'product_type' => 'Tube',
        'progress_status' => 'In Review', 'current_step' => 'Review', 'revision_no' => 0, 'created_by' => 'owner@local.test',
    ]);
    TrialReview::create(['trial_id' => $legacy->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Pending']);

    $codes = array_column(app(ProcessWatch::class)->build(watchAdmin())['stalled']['items'], 'trial_code');
    expect($codes)->toBe(['TRIAL-20260101-000000-WS06']);
});

test('visibility is the asking user\'s own: someone else\'s draft never appears', function () {
    watchLesson('review', 'QAC', 6, 24);
    watchTrial('TRIAL-20260101-000000-WS08', 'Draft', '500');

    expect(app(ProcessWatch::class)->build(watchAdmin())['total'])->toBe(0);
});

test('only pending departments of the current round count', function () {
    watchLesson('review', 'QAC', 6, 24);
    $trial = watchTrial('TRIAL-20260101-000000-WS09', 'In Review', '72', []);
    TrialReview::create(['trial_id' => $trial->id, 'department' => 'QAC', 'review_round' => 1, 'status' => 'Reviewed']);

    expect(app(ProcessWatch::class)->build(watchAdmin())['total'])->toBe(0);
});

test('the overview exposes the watch, adds one name-free fact and sends no notification', function () {
    watchLesson('review', 'QAC', 6, 24);
    watchTrial('TRIAL-20260101-000000-WS10', 'In Review', '72', ['QAC']);
    Http::fake();
    $notifications = DB::table('notifications')->count();
    $service = app(QualityOverview::class);
    $admin = watchAdmin();

    $overview = $service->build($admin);
    $facts = $service->facts($overview);

    expect($overview['watch']['total'])->toBe(1)
        ->and(implode(' ', $facts))->toContain('TRIAL-20260101-000000-WS10')
        ->and(DB::table('notifications')->count())->toBe($notifications);
    foreach ($facts as $fact) {
        expect($fact)->not->toContain('@')->not->toContain('Watch ');
    }

    $this->actingAs($admin)->get('/validation/overview')->assertOk()
        ->assertInertia(fn ($page) => $page->where('overview.watch.total', 1));

    // The page render may probe an Inertia SSR gateway; what must never happen is a call to the Vision Service.
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/insights'));
});

test('a trial far past the threshold is stalled and does not bury the newly late ones', function () {
    watchLesson('review', 'QAC', 6, 24);
    watchTrial('TRIAL-20260101-000000-WS11', 'In Review', '3000', ['QAC']);
    watchTrial('TRIAL-20260101-000000-WS12', 'In Review', '30', ['QAC']);

    $watch = app(ProcessWatch::class)->build(watchAdmin());

    expect($watch['total'])->toBe(1)
        ->and(array_column($watch['items'], 'trial_code'))->toBe(['TRIAL-20260101-000000-WS12'])
        ->and($watch['stalled']['total'])->toBe(1)
        ->and(array_column($watch['stalled']['items'], 'trial_code'))->toBe(['TRIAL-20260101-000000-WS11']);
});

test('the bot answers the process watch question from the same data, without names', function () {
    watchLesson('review', 'QAC', 6, 24);
    watchTrial('TRIAL-20260101-000000-WS13', 'In Review', '72', ['QAC']);
    watchTrial('TRIAL-20260101-000000-WS14', 'In Review', '3000', ['QAC']);

    $answer = $this->actingAs(watchAdmin())
        ->postJson(route('bot.ask'), ['question' => 'trial mana yang menunggu lebih lama dari biasanya?'])
        ->assertOk()->json();

    expect($answer['intent'])->toBe('process_watch')
        ->and($answer['text'])->toContain('TRIAL-20260101-000000-WS13')->toContain('QAC')
        ->not->toContain('TRIAL-20260101-000000-WS14')->not->toContain('@')
        ->and($answer['text'])->toContain('1 trial macet');
});

test('with no cohort baseline for a stage it falls back to the legacy baseline, and the cohort one wins when both exist', function () {
    watchLesson('review', 'QAC', 100, 200, AiLesson::KIND_STEP_DURATION_LEGACY);
    watchLesson('review', 'RNI', 100, 200, AiLesson::KIND_STEP_DURATION_LEGACY);
    watchLesson('review', 'RNI', 1, 10, AiLesson::KIND_STEP_DURATION);
    watchTrial('TRIAL-20260101-000000-WS20', 'In Review', '300', ['QAC']);
    $fresh = watchTrial('TRIAL-20260101-000000-WS21', 'In Review', '50', ['RNI']);

    $watch = app(ProcessWatch::class)->build(watchAdmin());

    $codes = array_column([...$watch['items'], ...$watch['stalled']['items']], 'trial_code');
    expect($watch['baseline'])->toBeTrue()
        ->and($codes)->toContain('TRIAL-20260101-000000-WS20') // legacy P90 200h, waited 300h
        ->and($codes)->toContain($fresh->trial_code); // cohort P90 10h wins over legacy 200h
});
