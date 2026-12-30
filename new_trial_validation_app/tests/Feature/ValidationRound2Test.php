<?php

use App\Actions\Trials\EnsureLineConfigurationDraft;
use App\Models\Improvement;
use App\Models\Product;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialDeleteRequest;
use App\Models\TrialLineConfigurationReport;
use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Validation\CaseToolingCodes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * Trial Validation v2.0 Tahap 8b, round 2: Line Configuration auto draft +
 * status list, Check Tooling code, "Pending delete" (D5), Improvement
 * evaluation UI data and "Buat Improvement" prefill.
 */

function r2Trial(string $status = 'In Review', string $category = 'Trial NPD base on sales forecast', string $owner = 'r2owner@local.test'): Trial
{
    $product = Product::create(['product_name' => 'R2 Cream '.uniqid(), 'finish_good_code' => 'FG-R2']);
    $product->is_active = true;
    $product->save();

    $trial = Trial::create([
        'trial_code' => 'TRIAL-R2-'.uniqid(),
        'product_id' => $product->id,
        'product_name' => $product->product_name,
        'finish_good_code' => 'FG-R2',
        'product_type' => 'Tube',
        'validation_category' => $category,
        'progress_status' => $status,
        'current_step' => 'Review',
        'created_by' => $owner,
        'validation_date' => '2026-11-20',
        'batch_number' => 'B1',
        'bulk_code' => 'BC1',
        'support_team' => 'QA',
        'initiated_person_team' => 'Someone',
        'reason' => 'Testing',
        'bom' => 'BOM',
        'revision_no' => 0,
    ]);

    test()->artisan('validation:backfill-cases')->assertSuccessful();

    return $trial;
}

test('an NPD trial gets an empty draft Line Configuration report once, other kinds do not', function () {
    $npd = r2Trial();
    $improvement = r2Trial('In Review', 'Validation');

    $draft = (new EnsureLineConfigurationDraft)($npd);
    expect($draft)->not->toBeNull()
        ->and($draft->submitted_at)->toBeNull()
        ->and($draft->trial_id)->toBe($npd->id);

    // Second call never touches an existing report.
    expect((new EnsureLineConfigurationDraft)($npd))->toBeNull()
        ->and(TrialLineConfigurationReport::where('trial_id', $npd->id)->count())->toBe(1);

    expect((new EnsureLineConfigurationDraft)($improvement))->toBeNull();
});

test('the Line Configuration list filters by status and shows the Check Tooling code', function () {
    $viewer = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $draftTrial = r2Trial();
    $doneTrial = r2Trial();
    (new EnsureLineConfigurationDraft)($draftTrial);
    TrialLineConfigurationReport::create([
        'trial_id' => $doneTrial->id, 'version' => 1, 'submitted_at' => now(),
        'checked_prod' => true, 'approved_pie' => true,
    ]);

    $case = ValidationCase::query()->whereIn('id', ValidationCaseLink::where('kind', 'trial')->where('ref_id', $draftTrial->id)->pluck('case_id'))->firstOrFail();
    $tooling = Tooling::create(['npd_no' => 'TLG-2026-001', 'product_name' => 'X']);
    ValidationCaseLink::create(['case_id' => $case->id, 'kind' => 'tooling', 'ref_id' => $tooling->id, 'ref_key' => (string) $tooling->id]);

    expect(CaseToolingCodes::forTrial($draftTrial->id))->toBe(['TLG-2026-001']);

    $this->actingAs($viewer)->get(route('validation.line-configuration.index', ['status' => 'draft']))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->has('rows', 1)
            ->where('rows.0.trial_id', $draftTrial->id)
            ->where('rows.0.status', 'draft')
            ->where('rows.0.tooling_codes.0', 'TLG-2026-001')
            ->where('counts.done', 1));

    $this->actingAs($viewer)->get(route('validation.line-configuration.index', ['status' => 'done']))
        ->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.trial_id', $doneTrial->id));
});

test('deleting a non-draft trial needs approval and shows Pending delete', function () {
    $owner = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'r2owner@local.test']);
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $trial = r2Trial('In Review');

    // Direct delete stays impossible for the owner once past Draft.
    $this->actingAs($owner)->delete(route('trials.destroy', $trial))->assertForbidden();

    $this->actingAs($owner)->post(route('trials.delete-request.store', $trial), [])->assertSessionHasErrors('reason');
    $this->actingAs($owner)->post(route('trials.delete-request.store', $trial), ['reason' => 'Salah input'])->assertRedirect();
    expect(TrialDeleteRequest::where('trial_id', $trial->id)->where('status', 'Pending')->count())->toBe(1);

    // One pending request at a time, and the owner cannot decide it.
    $this->actingAs($owner)->post(route('trials.delete-request.store', $trial), ['reason' => 'lagi'])->assertForbidden();
    $this->actingAs($owner)->post(route('trials.delete-request.approve', $trial))->assertForbidden();

    $this->actingAs($admin)->get(route('trials.index', 'tracking'))
        ->assertInertia(fn ($p) => $p->where('trials.data.0.pending_delete', true)->where('trials.data.0.can_decide_delete', true));

    $this->actingAs($admin)->post(route('trials.delete-request.approve', $trial))->assertRedirect();
    expect($trial->fresh()->deleted_at)->not->toBeNull()
        ->and(TrialDeleteRequest::where('trial_id', $trial->id)->value('status'))->toBe('Approved');
});

test('a rejected delete request leaves the trial untouched and a Draft is not requestable', function () {
    $owner = User::factory()->create(['role' => 'Staff', 'department' => 'PIE', 'email' => 'r2owner@local.test']);
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $trial = r2Trial('In Review');
    $draft = r2Trial('Draft');

    $this->actingAs($owner)->post(route('trials.delete-request.store', $draft), ['reason' => 'x'])->assertForbidden();

    $this->actingAs($owner)->post(route('trials.delete-request.store', $trial), ['reason' => 'x'])->assertRedirect();
    $this->actingAs($admin)->post(route('trials.delete-request.reject', $trial))->assertRedirect();

    expect($trial->fresh()->deleted_at)->toBeNull()
        ->and(TrialDeleteRequest::where('trial_id', $trial->id)->value('status'))->toBe('Rejected');

    // After a rejection the owner may ask again.
    $this->actingAs($owner)->post(route('trials.delete-request.store', $trial), ['reason' => 'again'])->assertRedirect();
});

test('the improvement board prefills from a trial and the show page carries the evaluation', function () {
    $pie = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $trial = r2Trial('Approved');
    $pie->forceFill(['role' => 'Admin'])->save();

    $this->actingAs($pie)->get(route('projects.improvements.index', ['from_trial' => $trial->id]))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('prefill.title', 'Improvement '.$trial->product_name)
            ->where('prefill.trial_id', $trial->id)
            ->where('can.create', true)
            ->where('prefill.trial_code', $trial->trial_code));

    $this->actingAs($pie)->get(route('projects.improvements.index'))
        ->assertInertia(fn ($p) => $p->where('prefill', null));

    $improvement = Improvement::create([
        'title' => 'Imp', 'department' => 'PIE', 'type' => 'Quality', 'issue' => 'i', 'status' => 'Baru',
        'submitted_by_user_id' => $pie->id, 'submitted_by_name' => $pie->name,
    ]);
    $this->actingAs($pie)->put(route('validation.improvements.evaluation', $improvement), ['aspects' => [
        'quality' => ['before_condition' => '2% reject', 'after_condition' => '0.5% reject', 'trial_date' => '2026-11-25'],
    ]])->assertRedirect();

    $this->actingAs($pie)->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($p) => $p->where('evaluations.quality.before_condition', '2% reject')
            ->where('evaluations.quality.trial_date', '2026-11-25'));
});

test('an improvement raised from a trial report is stamped as trial kind and tied to its Case on the server', function () {
    $trial = r2Trial('Approved');
    $caseId = ValidationCaseLink::query()->where('kind', 'trial')->where('ref_id', $trial->id)->value('case_id');
    $requester = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);

    // Any account that may view the trial can raise it, not only PIE.
    $this->actingAs($requester)->get(route('projects.improvements.index', ['from_trial' => $trial->id]))
        ->assertInertia(fn ($p) => $p->where('prefill.trial_id', $trial->id)->where('can.create', true));

    Storage::fake('project_files');
    $this->actingAs($requester)->post(route('projects.improvements.store'), [
        'title' => 'From trial', 'department' => 'PROD', 'type' => 'Quality', 'issue' => 'Leaks at the seal', 'background' => 'Seen in the trial', 'from_trial' => $trial->id,
        'files' => [UploadedFile::fake()->image('leak.jpg')],
    ])->assertRedirect();

    $improvement = Improvement::firstOrFail();
    expect($improvement->source)->toBe('trial')
        ->and($improvement->source_trial_id)->toBe($trial->id)
        ->and($improvement->status)->toBe('Baru');
    if ($caseId !== null) {
        expect(ValidationCaseLink::query()->where('kind', 'improvement')->where('ref_key', (string) $improvement->id)->value('case_id'))->toBe($caseId);
    }

    // The detail page links back to the trial for someone who may open it.
    $this->actingAs($requester)->get(route('projects.improvements.show', $improvement))
        ->assertInertia(fn ($p) => $p->where('improvement.source', 'trial')->where('improvement.source_trial.id', $trial->id));

    // A trial the requester cannot view is silently not a trial improvement.
    $draft = r2Trial('Draft');
    $this->actingAs($requester)->get(route('projects.improvements.index', ['from_trial' => $draft->id]))
        ->assertInertia(fn ($p) => $p->where('prefill', null));
});

test('the dashboard remembers the tab in a cookie and the Mixing tab counts Mixing v2 records', function () {
    $user = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);

    DB::table('vd_mixings')->insert([
        'mixing_code' => 'MIX-R2-1', 'product_name' => 'Mix R2', 'product_type' => 'Mixing',
        'progress_status' => 'In Review', 'current_step' => 'Review', 'created_by' => 'x@local.test',
        'mixing_machine' => 'Mixer 1', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn ($p) => $p->where('initialTab', 'fillpack')
            ->where('validationOverview.mixing.in_review', 1)
            ->where('validationOverview.mixing.machines.0.label', 'Mixer 1'));

    $this->actingAs($user)->withUnencryptedCookie('dashboard_tab', 'mixing')->get(route('dashboard'))
        ->assertInertia(fn ($p) => $p->where('initialTab', 'mixing'));

    $this->actingAs($user)->withUnencryptedCookie('dashboard_tab', 'mixing')->get(route('dashboard', ['tab' => 'project']))
        ->assertInertia(fn ($p) => $p->where('initialTab', 'project'));
});

test('the Mixing tab counts risk and type of shared Mixing v2 records and reports the older ones as unrecorded', function () {
    $user = User::factory()->create(['role' => 'Admin', 'department' => 'PIE']);
    $row = fn (string $code, string $status, ?string $risk, ?string $type) => [
        'mixing_code' => $code, 'product_name' => $code, 'product_type' => 'Mixing', 'progress_status' => $status,
        'current_step' => 'Review', 'created_by' => 'x@local.test', 'risk_level' => $risk, 'mixing_type' => $type,
        'created_at' => now(), 'updated_at' => now(),
    ];
    DB::table('vd_mixings')->insert([
        $row('MIX-K-1', 'In Review', 'High', 'first_batch'),
        $row('MIX-K-2', 'Approved', 'High', 'pilot'),
        $row('MIX-K-3', 'In Review', 'Low', 'rework'),
        $row('MIX-K-4', 'Draft', 'Medium', 'pilot'),
        $row('MIX-K-5', 'In Review', null, null),
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn ($p) => $p
            ->where('validationOverview.mixing.risk.0', ['label' => 'High', 'count' => 2])
            ->where('validationOverview.mixing.risk.1', ['label' => 'Medium', 'count' => 0])
            ->where('validationOverview.mixing.risk.2', ['label' => 'Low', 'count' => 1])
            ->where('validationOverview.mixing.types.0', ['label' => 'first_batch', 'count' => 1])
            ->where('validationOverview.mixing.types.1', ['label' => 'pilot', 'count' => 1])
            ->where('validationOverview.mixing.types.2', ['label' => 'rework', 'count' => 1])
            ->where('validationOverview.mixing.unrecorded', 1));
});
