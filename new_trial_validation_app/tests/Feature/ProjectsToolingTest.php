<?php

use App\Models\ActivityLog;
use App\Models\Improvement;
use App\Models\ImprovementFile;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Tooling;
use App\Models\User;
use App\Services\Projects\ToolingWorkflow;
use App\Support\ToolingOptions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('project_files');
});

function toolingUser(string $department, string $role = 'Staff'): User
{
    return User::factory()->create(['role' => $role, 'department' => $department]);
}

function toolingRequestPayload(array $overrides = []): array
{
    return array_merge([
        'npd_no' => '1200/NPD/PKD/11/2026',
        'request_date' => '2026-11-20',
        'requested_by_name' => 'PRNI Tester',
        'client_code' => 'SMB',
        'product_name' => 'Micellar Refill',
        'product_type' => 'skin_care',
        'packaging_type' => 'Spout Pouch',
        'bom_primary' => 'Pouch, spout cap',
        'links' => [['title' => 'Drawing', 'url' => 'https://example.test/drawing.pdf']],
    ], $overrides);
}

function toolingStep(Tooling $tooling, string $step): string
{
    return route('projects.toolings.steps', ['tooling' => $tooling->id, 'step' => $step]);
}

test('tooling roles come from the department or review unit; admin and viewer hold none', function () {
    expect(ToolingWorkflow::rolesFor(toolingUser('PRNI')))->toBe(['prni'])
        ->and(ToolingWorkflow::rolesFor(toolingUser('RNI', 'RNI')))->toBe(['rni'])
        ->and(ToolingWorkflow::rolesFor(toolingUser('PRD')))->toBe(['production'])
        ->and(ToolingWorkflow::rolesFor(User::factory()->create(['role' => 'Staff', 'department' => 'QA', 'review_unit' => 'PROD'])))->toBe(['production'])
        ->and(ToolingWorkflow::rolesFor(toolingUser('PI')))->toBe(['pi'])
        ->and(ToolingWorkflow::rolesFor(toolingUser('PIE')))->toBe(['pi'])
        ->and(ToolingWorkflow::rolesFor(toolingUser('IT', 'Admin')))->toBe([])
        ->and(ToolingWorkflow::rolesFor(toolingUser('PRNI', 'Viewer')))->toBe([])
        ->and(ToolingWorkflow::rolesFor(toolingUser('QA')))->toBe([]);
});

test('a request cannot be saved while a required field is blank', function () {
    $prni = toolingUser('PRNI');

    foreach (['npd_no', 'request_date', 'requested_by_name', 'client_code', 'product_name', 'product_type', 'packaging_type', 'bom_primary'] as $field) {
        $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload([$field => '']))
            ->assertSessionHasErrors($field);
    }

    expect(Tooling::count())->toBe(0);
});

test('only PRNI (or admin) creates a request; only participating departments read the list', function () {
    $this->actingAs(toolingUser('RNI'))->post(route('projects.toolings.store'), toolingRequestPayload())->assertForbidden();

    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload(['packaging_type' => 'Lip Tube']))
        ->assertRedirect();

    $tooling = Tooling::firstOrFail();
    expect($tooling->status)->toBe(ToolingOptions::STATUS_WAITING_RNI_SAMPLE)
        ->and($tooling->sample_status)->toBe('Menunggu Sampel')
        ->and($tooling->submitted_by_user_id)->toBe($prni->id)
        ->and($tooling->is_critical)->toBeTrue() // tube packaging
        ->and($tooling->links)->toBe([['title' => 'Drawing', 'url' => 'https://example.test/drawing.pdf']])
        ->and($tooling->history_log[0]['action'])->toBe('CREATE');

    // Everybody reads it; only PRNI creates.
    $this->actingAs(toolingUser('RNI'))->get(route('projects.toolings.index', ['scope' => 'all']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('toolings/index')->has('items', 1)->where('can.create', false));

    $this->actingAs(toolingUser('QA', 'Viewer'))->get(route('projects.toolings.index', ['scope' => 'all']))->assertOk()
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('can.create', false));
    $this->actingAs(toolingUser('QA'))->get(route('projects.toolings.create'))->assertForbidden();

    // With the observer list narrowed, departments outside the flow are kept out again.
    config(['projects.observer_departments' => ['BM']]);
    $this->actingAs(toolingUser('QA'))->get(route('projects.toolings.index'))->assertForbidden();
    $this->actingAs(toolingUser('QA'))->get(route('projects.toolings.show', $tooling))->assertForbidden();
    $this->actingAs(toolingUser('QA'))->get(route('projects.toolings.pdf', $tooling))->assertForbidden();
    $this->actingAs(toolingUser('QA'))->get(route('projects.toolings.report'))->assertForbidden();
    $this->actingAs(toolingUser('QA'))->get(route('projects.toolings.report.export'))->assertForbidden();
});

test('the full flow reaches Approved with password e-signatures in the right order', function () {
    $prni = toolingUser('PRNI');
    $rni = toolingUser('RNI');
    $pie = toolingUser('PI');
    $prod = toolingUser('PRD');

    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();

    // PIE cannot check before the sample arrived and PRNI/RNI signed.
    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-check'), ['tools' => [['tool' => 'Nozzle']], 'recommended_machine' => 'X', 'need_invest' => 'NO', 'risk_level' => 'Low risk', 'signature_password' => 'password'])
        ->assertForbidden();
    // Production cannot sign before PIE.
    $this->actingAs($prod)->post(toolingStep($tooling, 'sign-production'), ['signature_password' => 'password'])->assertForbidden();
    // RNI cannot sign the PRNI box.
    $this->actingAs($rni)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'password'])->assertForbidden();

    $this->actingAs($prni)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'password'])->assertRedirect();
    $this->actingAs($prni)->post(toolingStep($tooling, 'send-sample'), ['date' => '2026-11-21', 'note' => '5 pcs'])->assertRedirect();
    expect($tooling->fresh()->sample_status)->toBe('Sampel Sedang Dikirim');

    $this->actingAs($rni)->post(toolingStep($tooling, 'sign-rni'), [
        'formula_info' => 'Liquid, bubbles under pressure', 'volume_suggest' => '250 ml', 'signature_password' => 'password',
    ])->assertRedirect();
    expect($tooling->fresh()->status)->toBe(ToolingOptions::STATUS_WAITING_SAMPLE);

    Carbon::setTestNow('2026-11-20 09:00:00'); // Friday
    $this->actingAs($pie)->post(toolingStep($tooling, 'receive-sample'), ['date' => '2026-11-20'])->assertRedirect();
    Carbon::setTestNow();
    $fresh = $tooling->fresh();
    expect($fresh->status)->toBe(ToolingOptions::STATUS_PIE_CHECK)
        ->and($fresh->due_date->toDateString())->toBe('2026-11-27') // 5 working days
        ->and($fresh->sample_received_by_user_id)->toBe($pie->id);

    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-check'), [
        'tools' => [['tool' => 'Nozzle', 'actual' => 'Ready', 'status' => 'OK'], ['tool' => 'Capping', 'actual' => 'Not ready', 'status' => 'Need New'], ['tool' => '', 'actual' => '']],
        'recommended_machine' => 'Tamru filling', 'need_invest' => 'YES', 'need_invest_note' => 'Capping tool', 'risk_level' => 'Medium risk',
        'signature_password' => 'password',
    ])->assertRedirect();
    $fresh = $tooling->fresh();
    expect($fresh->status)->toBe(ToolingOptions::STATUS_PRODUCTION)
        ->and($fresh->sample_status)->toBe('Selesai Dicek')
        ->and($fresh->items()->count())->toBe(2)
        ->and($fresh->pi_owner_user_id)->toBe($pie->id);

    $this->actingAs($prod)->post(toolingStep($tooling, 'sign-production'), ['note' => 'OK for line 3', 'signature_password' => 'password'])->assertRedirect();
    $fresh = $tooling->fresh();
    expect($fresh->status)->toBe(ToolingOptions::STATUS_APPROVED)
        ->and($fresh->approvals()->where('approved', true)->count())->toBe(4)
        ->and($fresh->approvalFor('production')->signer_user_id)->toBe($prod->id)
        ->and($fresh->approvalFor('production')->signature_method)->toBe('password')
        ->and(array_column($fresh->history_log, 'action'))->toBe(['CREATE', 'SIGN_PRNI', 'SEND_SAMPLE', 'SIGN_RNI', 'RECEIVE_SAMPLE', 'PIE_CHECK', 'SIGN_PRODUCTION'])
        ->and(ActivityLog::where('module', 'TOOLING')->where('record_id', (string) $tooling->id)->count())->toBe(7);

    // Finished: no more signing or editing.
    $this->actingAs($prni)->get(route('projects.toolings.edit', $tooling))->assertForbidden();
});

test('a wrong e-signature password is rejected and nothing is signed', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();

    $this->actingAs($prni)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'wrong'])
        ->assertSessionHasErrors('signature_password');

    expect($tooling->fresh()->isSigned('prni'))->toBeFalse()
        ->and($tooling->fresh()->history_log)->toHaveCount(1);
});

test('hold stops signing until resumed; reject is final', function () {
    $prni = toolingUser('PRNI');
    $rni = toolingUser('RNI');
    $pie = toolingUser('PIE');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();
    $this->actingAs($prni)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'password']);

    $this->actingAs($rni)->post(toolingStep($tooling, 'hold'), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($pie)->post(toolingStep($tooling, 'hold'), ['reason' => 'Drawing missing'])->assertRedirect();
    expect($tooling->fresh()->status)->toBe(ToolingOptions::STATUS_HOLD);

    $this->actingAs($rni)->post(toolingStep($tooling, 'sign-rni'), ['formula_info' => 'a', 'volume_suggest' => 'b', 'signature_password' => 'password'])->assertForbidden();
    // PRNI may still fix the request while on hold.
    $this->actingAs($prni)->put(route('projects.toolings.update', $tooling), toolingRequestPayload(['product_name' => 'Fixed']))->assertRedirect();

    $this->actingAs($pie)->post(toolingStep($tooling, 'resume'), [])->assertRedirect();
    expect($tooling->fresh()->status)->toBe(ToolingOptions::STATUS_WAITING_RNI_SAMPLE)
        ->and($tooling->fresh()->product_name)->toBe('Fixed');

    $this->actingAs($pie)->post(toolingStep($tooling, 'reject'), ['reason' => 'Not feasible'])->assertRedirect();
    expect($tooling->fresh()->status)->toBe(ToolingOptions::STATUS_REJECTED)
        ->and($tooling->fresh()->status_reason)->toBe('Not feasible');
    $this->actingAs($rni)->post(toolingStep($tooling, 'sign-rni'), ['formula_info' => 'a', 'volume_suggest' => 'b', 'signature_password' => 'password'])->assertForbidden();
});

test('Need Invest = YES can be promoted once to a Tooling Investment project', function () {
    $pie = toolingUser('PI');
    $tooling = Tooling::create(['npd_no' => '1300/NPD', 'product_name' => 'Cushion', 'packaging_type' => 'Cushion', 'status' => ToolingOptions::STATUS_PRODUCTION, 'need_invest' => 'YES', 'risk_level' => 'High risk', 'pi_owner_user_id' => $pie->id]);
    $tooling->approvals()->create(['role' => 'pi', 'approved' => true, 'signer_name' => 'PIE']);

    $this->actingAs(toolingUser('RNI'))->post(route('projects.toolings.promote', $tooling))->assertForbidden();
    $this->actingAs($pie)->post(route('projects.toolings.promote', $tooling))->assertRedirect();

    $project = Project::firstOrFail();
    expect($project->category)->toBe('Tooling NPD')
        ->and($project->priority)->toBe('High')
        ->and($project->pic_user_id)->toBe($pie->id)
        ->and($tooling->fresh()->project_id)->toBe($project->id);

    $this->actingAs($pie)->post(route('projects.toolings.promote', $tooling))->assertForbidden();
});

test('files upload and download through the policy; the detail page shows the next action', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();

    $this->actingAs($prni)->post(route('projects.toolings.files.store', $tooling), [
        'file' => UploadedFile::fake()->createWithContent('drawing.pdf', "%PDF-1.4\n%test\n"),
        'description' => 'Technical drawing',
    ])->assertRedirect();
    $file = ProjectFile::where('tooling_id', $tooling->id)->firstOrFail();
    expect($file->context)->toBe('tooling');

    $this->actingAs(toolingUser('RNI'))->get(route('projects.toolings.files.show', [$tooling->id, $file->id]))->assertOk();
    $this->actingAs(toolingUser('QA', 'Viewer'))->get(route('projects.toolings.files.show', [$tooling->id, $file->id]))->assertOk();
    $this->actingAs(toolingUser('RNI'))->post(route('projects.toolings.files.store', $tooling), ['file' => UploadedFile::fake()->create('x.pdf')])->assertRedirect();
    $this->actingAs(toolingUser('QA', 'Viewer'))->post(route('projects.toolings.files.store', $tooling), ['file' => UploadedFile::fake()->create('x.pdf')])->assertForbidden();

    $this->actingAs($prni)->get(route('projects.toolings.show', $tooling))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('toolings/show')
            ->where('tooling.my_action', 'sign_prni')
            ->where('can.signPrni', true)
            ->where('can.pieCheck', false)
            ->has('files', 2)
            ->has('tooling.approvals', 4));
});

test('My Work lists the Check Tooling steps waiting on the user', function () {
    $prni = toolingUser('PRNI');
    $rni = toolingUser('RNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());

    $this->actingAs($rni)->get(route('my-work'))
        ->assertInertia(fn ($page) => $page
            ->where('pending.todo', fn ($todo) => collect($todo)->where('doc', 'tooling')->pluck('action')->all() === ['sign_rni']));

    $this->actingAs(toolingUser('QA'))->get(route('my-work'))
        ->assertInertia(fn ($page) => $page->where('pending.todo', fn ($todo) => collect($todo)->where('doc', 'tooling')->isEmpty()));

    $this->actingAs($rni)->get(route('projects.toolings.index', ['scope' => 'mine']))
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('kpi.mine', 1));
});

test('the improvement reviewer records the after result and after evidence files', function () {
    $owner = toolingUser('PROD');
    $pi = toolingUser('PI', 'Team Leader');
    $improvement = Improvement::create(['title' => 'Guide', 'submitted_by_user_id' => $owner->id, 'status' => 'Disetujui']);

    $this->actingAs($pi)->post(route('projects.improvements.review', $improvement), [
        'status' => 'Selesai', 'decision' => 'Suggestion Only', 'pi_reason' => 'Cukup dengan guide', 'pi_suggestion' => 'Pakai guide',
        'after_condition' => 'Guide centered', 'after_result' => 'Trial OK', 'after_date' => '2026-11-17', 'after_pic' => 'Rozy',
    ])->assertRedirect();
    $fresh = $improvement->fresh();
    expect($fresh->status)->toBe('Selesai')
        ->and($fresh->after_result)->toBe('Trial OK')
        ->and($fresh->after_date->toDateString())->toBe('2026-11-17');

    $this->actingAs($pi)->post(route('projects.improvements.files.store', $improvement), [
        'file' => UploadedFile::fake()->createWithContent('after.pdf', "%PDF-1.4\n%x\n"), 'phase' => 'after',
    ])->assertRedirect();
    expect(ImprovementFile::firstOrFail()->phase)->toBe('after');
});

test('drawings attached while creating a request are stored, and a bad one only warns', function () {
    $prni = toolingUser('PRNI');

    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload([
        'drawings' => [
            UploadedFile::fake()->createWithContent('drawing.pdf', "%PDF-1.4\n%test\n"),
            UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;'),
        ],
    ]))->assertRedirect();

    $tooling = Tooling::firstOrFail(); // the request itself is always created
    $files = ProjectFile::where('tooling_id', $tooling->id)->get();

    expect($files)->toHaveCount(1)
        ->and($files->first()->file_name)->toBe('drawing.pdf');
});

test('an admin manages requests and may sign a box, but is not nagged in "your action"', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();
    $admin = User::factory()->create(['role' => 'Admin', 'department' => 'PRNI']);

    expect($admin->can('signPrni', $tooling))->toBeTrue()
        ->and($admin->can('update', $tooling))->toBeTrue()
        ->and($admin->can('assign', $tooling))->toBeTrue()
        ->and($admin->can('delete', $tooling))->toBeTrue()
        ->and(ToolingWorkflow::pendingActionFor($tooling, $admin))->toBeNull();

    $this->actingAs($admin)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'password'])->assertRedirect();
    expect($tooling->fresh()->isSigned('prni'))->toBeTrue();
});

test('a box assigned to one person is signed only by that person or an admin', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();
    $rniA = toolingUser('RNI');
    $rniB = toolingUser('RNI');

    $this->actingAs($prni)->post(toolingStep($tooling, 'assign'), ['assignees' => ['rni' => $rniA->id]])->assertRedirect();
    expect($tooling->fresh()->assigneeFor('rni'))->toBe($rniA->id);

    $payload = ['formula_info' => 'F', 'volume_suggest' => '100', 'signature_password' => 'password'];
    $this->actingAs($rniB)->post(toolingStep($tooling, 'sign-rni'), $payload)->assertForbidden();
    $this->actingAs($rniA)->post(toolingStep($tooling, 'sign-rni'), $payload)->assertRedirect();
    expect($tooling->fresh()->isSigned('rni'))->toBeTrue();
});

test('with nobody assigned anyone in the department group may sign', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();
    $rni = toolingUser('RNI');

    expect($rni->can('signRni', $tooling))->toBeTrue();

    $this->actingAs($prni)->post(toolingStep($tooling, 'assign'), ['assignees' => ['rni' => $rni->id]]);
    $this->actingAs($prni)->post(toolingStep($tooling, 'assign'), ['assignees' => ['rni' => '']]);
    expect($tooling->fresh()->assigneeFor('rni'))->toBeNull()
        ->and(toolingUser('RNI')->can('signRni', $tooling->fresh()))->toBeTrue();
});

test('assignment is limited to PRNI or admin and to users of that box department', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();
    $rni = toolingUser('RNI');
    $pie = toolingUser('PIE');

    $this->actingAs($rni)->post(toolingStep($tooling, 'assign'), ['assignees' => ['rni' => $rni->id]])->assertForbidden();

    // a PIE user cannot be put on the RNI box
    $this->actingAs($prni)->post(toolingStep($tooling, 'assign'), ['assignees' => ['rni' => $pie->id]])->assertSessionHasErrors('assignees');
    expect($tooling->fresh()->assigneeFor('rni'))->toBeNull();
});

test('a signed box keeps its signer when assignments change', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();
    $otherPrni = toolingUser('PRNI');

    $this->actingAs($prni)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'password'])->assertRedirect();
    $this->actingAs($prni)->post(toolingStep($tooling, 'assign'), ['assignees' => ['prni' => $otherPrni->id]])->assertRedirect();

    expect($tooling->fresh()->assigneeFor('prni'))->toBeNull();
});

test('one person cannot sign two boxes on the same request', function () {
    $both = User::factory()->create(['role' => 'Staff', 'department' => 'PRNI', 'review_unit' => 'RNI']);
    $this->actingAs($both)->post(route('projects.toolings.store'), toolingRequestPayload());
    $tooling = Tooling::firstOrFail();

    $this->actingAs($both)->post(toolingStep($tooling, 'sign-prni'), ['signature_password' => 'password'])->assertRedirect();
    expect($tooling->fresh()->isSigned('prni'))->toBeTrue();

    $this->actingAs($both)->post(toolingStep($tooling, 'sign-rni'), ['signature_password' => 'password', 'formula_info' => 'x'])->assertForbidden();
    expect($tooling->fresh()->isSigned('rni'))->toBeFalse();

    // A different RNI person can still sign.
    $rni = toolingUser('RNI');
    expect($rni->can('signRni', $tooling))->toBeTrue();
});

test('the Check Tooling list sorts by form number, name and update time, and searches the form code', function () {
    $prni = toolingUser('PRNI');
    foreach ([['9/NPD/A', 'Zeta'], ['120/NPD/B', 'Alpha'], ['15/NPD/C', 'Mid']] as [$npd, $name]) {
        $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload(['npd_no' => $npd, 'product_name' => $name]))->assertRedirect();
    }
    $reader = toolingUser('RNI', 'RNI');
    $order = fn (array $query) => $this->actingAs($reader)->get(route('projects.toolings.index', ['scope' => 'all'] + $query))
        ->viewData('page')['props']['items'];

    expect(collect($order(['sort' => 'npd_desc']))->pluck('npd_no')->all())->toBe(['120/NPD/B', '15/NPD/C', '9/NPD/A'])
        ->and(collect($order(['sort' => 'npd_asc']))->pluck('npd_no')->all())->toBe(['9/NPD/A', '15/NPD/C', '120/NPD/B'])
        ->and(collect($order(['sort' => 'name_asc']))->pluck('product_name')->all())->toBe(['Alpha', 'Mid', 'Zeta'])
        ->and(collect($order(['sort' => 'updated_desc']))->pluck('npd_no')->first())->toBe('15/NPD/C')
        ->and(collect($order(['q' => Tooling::firstOrFail()->doc_code]))->count())->toBe(3);
});

test('a BM observer reads every Check Tooling request and project but never creates, edits or signs', function () {
    $prni = toolingUser('PRNI');
    $this->actingAs($prni)->post(route('projects.toolings.store'), toolingRequestPayload())->assertRedirect();
    $tooling = Tooling::firstOrFail();
    $project = Project::create(['name' => 'Tracked by BM', 'pic_user_id' => toolingUser('PIE')->id]);

    $bm = toolingUser('BM', 'Viewer');

    expect(ToolingWorkflow::rolesFor($bm))->toBe([])
        ->and(ToolingWorkflow::canSeeAll($bm))->toBeTrue()
        ->and($bm->can('view', $tooling))->toBeTrue()
        ->and($bm->can('create', Tooling::class))->toBeFalse()
        ->and($bm->can('update', $tooling))->toBeFalse()
        ->and($bm->can('signPrni', $tooling))->toBeFalse()
        ->and($bm->can('signRni', $tooling))->toBeFalse()
        ->and($bm->can('viewAny', Project::class))->toBeTrue()
        ->and($bm->can('view', $project))->toBeTrue()
        ->and($bm->can('create', Project::class))->toBeFalse()
        ->and($bm->can('update', $project))->toBeFalse()
        ->and($bm->can('access-finance'))->toBeFalse();

    $this->actingAs($bm)->get(route('projects.toolings.index', ['scope' => 'all']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('items', 1)->where('can.create', false)
            ->where('canViewToolings', true)->where('canViewProjects', true)->where('canAccessFinance', false));
    $this->actingAs($bm)->get(route('projects.toolings.show', $tooling))->assertOk();
    $this->actingAs($bm)->get(route('projects.toolings.report'))->assertOk();
    $this->actingAs($bm)->get(route('projects.index'))->assertOk();
    $this->actingAs($bm)->get(route('projects.show', $project))->assertOk();
    $this->actingAs($bm)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->whereNot('projectOverview', null));
    $this->actingAs($bm)->post(route('projects.toolings.store'), toolingRequestPayload())->assertForbidden();

    // Every write ability stays closed, also when the request is posted directly (no button needed).
    foreach (['update', 'signPrni', 'sendSample', 'signRni', 'receiveSample', 'pieCheck', 'pieCorrect', 'signProduction',
        'assign', 'hold', 'reject', 'resume', 'attach', 'deleteFile', 'promote', 'delete'] as $ability) {
        expect($bm->can($ability, $tooling))->toBeFalse("BM must not {$ability}");
    }
    foreach (['sign-prni', 'send-sample', 'sign-rni', 'receive-sample', 'hold', 'reject', 'assign'] as $step) {
        $this->actingAs($bm)->post(toolingStep($tooling, $step), ['password' => 'password', 'date' => '2026-11-21', 'reason' => 'x'])
            ->assertForbidden();
    }
    $this->actingAs($bm)->put(route('projects.toolings.update', $tooling), toolingRequestPayload())->assertForbidden();
    $this->actingAs($bm)->post(route('projects.toolings.files.store', $tooling), [])->assertForbidden();
    $this->actingAs($bm)->put(route('projects.update', $project), ['name' => 'Hijack'])->assertForbidden();
    $this->actingAs($bm)->post(route('projects.stages.store', $project), ['name' => 'X'])->assertForbidden();
    $this->actingAs($bm)->post(route('projects.milestones.store', $project), ['title' => 'X'])->assertForbidden();
    $this->actingAs($bm)->post(route('projects.quotations.store', $project), [])->assertForbidden();
    $this->actingAs($bm)->delete(route('projects.destroy', $project))->assertForbidden();
    expect($tooling->fresh()->approvals()->count())->toBe(0)
        ->and($project->fresh()->name)->toBe('Tracked by BM');

    // The observer list is configurable; with it empty BM falls back to "own requests only".
    config(['projects.observer_departments' => []]);
    $this->actingAs($bm)->get(route('projects.toolings.index'))->assertForbidden();
    $this->actingAs($bm)->get(route('projects.index'))->assertForbidden();
});

/** A request PIE has checked and signed, waiting for Production. */
function checkedTooling(User $pie, array $attrs = []): Tooling
{
    $tooling = Tooling::create([...[
        'npd_no' => '1210/NPD', 'product_name' => 'Serum', 'status' => ToolingOptions::STATUS_PRODUCTION, 'sample_status' => 'Selesai Dicek',
        'recommended_machine' => 'Line 1', 'need_invest' => 'YES', 'risk_level' => 'Low risk', 'pi_owner_user_id' => $pie->id, 'pi_owner_name' => $pie->name,
    ], ...$attrs]);
    $tooling->items()->create(['tool' => 'Nozzle', 'actual' => 'Ready', 'status' => 'OK', 'sort_order' => 0]);
    foreach (['prni', 'rni', 'pi'] as $role) {
        $tooling->approvals()->create([
            'role' => $role, 'approved' => true, 'signer_name' => $role, 'signer_user_id' => $role === 'pi' ? $pie->id : null,
            'signed_at' => '2026-12-30 09:00:00', 'sign_date' => '2026-12-30', 'signature_method' => 'password',
        ]);
    }

    return $tooling;
}

function correctionPayload(array $overrides = []): array
{
    return [...[
        'tools' => [['tool' => 'Nozzle', 'actual' => 'Worn', 'status' => 'Need New']], 'recommended_machine' => 'Line 2',
        'need_invest' => 'YES', 'risk_level' => 'Low risk', 'reason' => 'Salah pilih line', 'signature_password' => 'password',
    ], ...$overrides];
}

test('PIE corrects its signed check until Production signs, without going back to PRNI', function () {
    $pie = toolingUser('PIE');
    $tooling = checkedTooling($pie);

    $this->actingAs($pie)->get(route('projects.toolings.show', $tooling))
        ->assertInertia(fn ($page) => $page->where('can.pieCorrect', true)->where('can.pieCheck', false));

    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload(['reason' => '']))->assertSessionHasErrors('reason');
    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload(['signature_password' => 'wrong']))->assertSessionHasErrors('signature_password');
    expect($tooling->fresh()->recommended_machine)->toBe('Line 1');

    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload())->assertSessionHasNoErrors()->assertRedirect();

    $fresh = $tooling->fresh();
    $entry = collect($fresh->history_log)->last();
    expect($fresh->status)->toBe(ToolingOptions::STATUS_PRODUCTION)
        ->and($fresh->recommended_machine)->toBe('Line 2')
        ->and($fresh->items()->pluck('actual')->all())->toBe(['Worn'])
        ->and($fresh->isSigned('prni') && $fresh->isSigned('rni') && $fresh->isSigned('pi'))->toBeTrue()
        ->and($fresh->approvalFor('pi')->signed_at->toDateString())->toBe(Carbon::today()->toDateString())
        ->and($fresh->approvalFor('pi')->note)->toBe('Salah pilih line')
        ->and($entry['action'])->toBe('PIE_CORRECT')
        ->and($entry['changes'])->toBe([
            ['field' => 'tools', 'old' => 'Nozzle: Ready (OK)', 'new' => 'Nozzle: Worn (Need New)'],
            ['field' => 'recommended_machine', 'old' => 'Line 1', 'new' => 'Line 2'],
        ])
        ->and(ActivityLog::where('action', 'PIE_CORRECT')->sole()->old_data)->toContain('Line 1');

    $this->actingAs($pie)->get(route('projects.toolings.show', $tooling))
        ->assertInertia(fn ($page) => $page->where('tooling.history.0.changes.1.new', 'Line 2'));
});

test('a signed check is closed to other teams, before PIE signs, on hold and after Production signed', function () {
    $pie = toolingUser('PIE');
    $tooling = checkedTooling($pie);

    foreach (['PRNI', 'RNI', 'PRD', 'QA'] as $department) {
        $this->actingAs(toolingUser($department))->post(toolingStep($tooling, 'pie-correct'), correctionPayload())->assertForbidden();
    }

    $tooling->update(['status' => ToolingOptions::STATUS_HOLD]);
    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload())->assertForbidden();

    $this->actingAs($pie)->post(toolingStep($tooling, 'resume'))->assertRedirect();
    expect($pie->can('pieCorrect', $tooling->fresh()))->toBeTrue();

    $this->actingAs(toolingUser('PRD'))->post(toolingStep($tooling, 'sign-production'), ['signature_password' => 'password'])->assertSessionHasNoErrors();
    expect($tooling->fresh()->status)->toBe(ToolingOptions::STATUS_APPROVED);
    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload())->assertForbidden();

    $unsigned = checkedTooling($pie);
    $unsigned->approvals()->where('role', 'pi')->delete();
    $this->actingAs($pie)->post(toolingStep($unsigned, 'pie-correct'), correctionPayload())->assertForbidden();
});

test('Production cannot sign a check that PIE corrected after the page was opened', function () {
    $pie = toolingUser('PIE');
    $prod = toolingUser('PRD');
    $tooling = checkedTooling($pie);
    $seen = $tooling->approvalFor('pi')->signed_at->getTimestamp();

    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload())->assertSessionHasNoErrors();

    $this->actingAs($prod)->post(toolingStep($tooling, 'sign-production'), ['signature_password' => 'password', 'pie_signed_at' => $seen])
        ->assertSessionHasErrors('signature_password');
    expect($tooling->fresh()->isSigned('production'))->toBeFalse();

    $latest = $tooling->fresh()->approvalFor('pi')->signed_at->getTimestamp();
    $this->actingAs($prod)->post(toolingStep($tooling, 'sign-production'), ['signature_password' => 'password', 'pie_signed_at' => $latest])
        ->assertSessionHasNoErrors();
    expect($tooling->fresh()->isSigned('production'))->toBeTrue();
});

test('need invest stays YES once the investment project exists', function () {
    $pie = toolingUser('PIE');
    $project = Project::create(['code' => 'PRJ-901', 'name' => 'Tooling invest', 'category' => 'Tooling NPD', 'status' => 'Not Started']);
    $tooling = checkedTooling($pie, ['project_id' => $project->id]);

    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload(['need_invest' => 'NO']))->assertSessionHasErrors('need_invest');
    expect($tooling->fresh()->need_invest)->toBe('YES');

    $this->actingAs($pie)->post(toolingStep($tooling, 'pie-correct'), correctionPayload())->assertSessionHasNoErrors();
});
