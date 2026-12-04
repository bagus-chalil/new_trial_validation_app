<?php

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\ProjectStageTemplate;
use App\Models\Tooling;
use App\Models\User;
use App\Services\Projects\StageScheduler;
use App\Support\ToolingOptions;
use Illuminate\Support\Carbon;

function templateStaff(string $department = 'PI'): User
{
    return User::factory()->create(['role' => 'Staff', 'department' => $department]);
}

function toolingTemplate(): ProjectStageTemplate
{
    return ProjectStageTemplate::create([
        'name' => 'Tooling Investment',
        'category' => 'Tooling NPD',
        'owner_name' => 'Zahra',
        'stages' => [
            ['name' => 'Received Actual Packaging Sample from PRNI', 'pic' => 'Zahra', 'days' => 1, 'par' => false],
            ['name' => 'Request Quotation', 'pic' => 'Zahra', 'days' => 5, 'par' => false],
            ['name' => 'Parallel Check', 'pic' => '', 'days' => 3, 'par' => true],
            ['name' => 'Trial Validation', 'pic' => 'Zahra', 'days' => 1, 'par' => false],
        ],
    ]);
}

function templateProject(User $owner, array $attributes = []): Project
{
    return Project::create($attributes + [
        'name' => 'P',
        'category' => 'Tooling NPD',
        'status' => 'On Progress',
        'priority' => 'Medium',
        'pic_user_id' => $owner->id,
        'created_by_user_id' => $owner->id,
    ]);
}

test('the scheduler lays stages out in sequence and keeps parallel ones on the previous start', function () {
    $rows = (new StageScheduler)->build(toolingTemplate()->stages, Carbon::parse('2026-10-06'));

    expect($rows)->toHaveCount(4)
        ->and($rows[0]['plan_start'])->toBe('2026-10-06')->and($rows[0]['plan_end'])->toBe('2026-10-06')
        ->and($rows[1]['plan_start'])->toBe('2026-10-07')->and($rows[1]['plan_end'])->toBe('2026-10-11')
        ->and($rows[2]['plan_start'])->toBe('2026-10-07')->and($rows[2]['plan_end'])->toBe('2026-10-09')
        ->and($rows[2]['is_parallel'])->toBeTrue()
        ->and($rows[3]['plan_start'])->toBe('2026-10-12')
        ->and($rows[3]['stage_type'])->toBe('Validation');
});

test('Check Tooling -> Project now gets the Tooling NPD template stages, period and log', function () {
    $pie = templateStaff();
    toolingTemplate();
    $tooling = Tooling::create(['npd_no' => '1146/NPD', 'product_name' => 'Rose', 'packaging_type' => 'Compact', 'status' => ToolingOptions::STATUS_PRODUCTION, 'need_invest' => 'YES', 'risk_level' => 'High risk', 'pi_owner_user_id' => $pie->id]);
    $tooling->approvals()->create(['role' => 'pi', 'approved' => true, 'signer_name' => 'PIE']);

    $this->actingAs($pie)->post(route('projects.toolings.promote', $tooling))->assertRedirect();

    $project = Project::firstOrFail();
    $stages = $project->stages()->orderBy('sort_order')->get();

    expect($stages)->toHaveCount(4)
        ->and($stages->first()->plan_start->toDateString())->toBe(Carbon::today()->toDateString())
        ->and($project->start_date->toDateString())->toBe(Carbon::today()->toDateString())
        ->and($project->end_date->toDateString())->toBe($stages->max('plan_end')->toDateString())
        ->and($project->progress)->toBe(0)
        ->and(ActivityLog::where('module', 'PROJECT')->where('action', 'FROM_TOOLING')->exists())->toBeTrue();
});

test('Check Tooling -> Project without any template still creates the project', function () {
    $pie = templateStaff();
    $tooling = Tooling::create(['npd_no' => '1', 'product_name' => 'X', 'status' => ToolingOptions::STATUS_PRODUCTION, 'need_invest' => 'YES', 'pi_owner_user_id' => $pie->id]);
    $tooling->approvals()->create(['role' => 'pi', 'approved' => true, 'signer_name' => 'PIE']);

    $this->actingAs($pie)->post(route('projects.toolings.promote', $tooling))->assertRedirect();

    expect(Project::firstOrFail()->stages()->count())->toBe(0);
});

test('load replaces the stages and insert appends; both follow the chosen start date', function () {
    $pie = templateStaff();
    $template = toolingTemplate();
    $project = templateProject($pie);
    $project->stages()->create(['name' => 'Old stage', 'sort_order' => 1, 'status' => 'Not Started', 'progress' => 0]);

    $this->actingAs($pie)->post(route('projects.stage-templates.apply', $project), ['template_id' => $template->id, 'mode' => 'insert', 'start_date' => '2026-12-01'])->assertRedirect();
    expect($project->stages()->count())->toBe(5);

    $this->actingAs($pie)->post(route('projects.stage-templates.apply', $project), ['template_id' => $template->id, 'mode' => 'replace', 'start_date' => '2026-12-01'])->assertRedirect();
    $project->refresh();
    expect($project->stages()->count())->toBe(4)
        ->and($project->stages()->where('name', 'Old stage')->exists())->toBeFalse()
        ->and($project->start_date->toDateString())->toBe('2026-12-01');
});

test('reschedule keeps lengths and parallel flags but moves every date', function () {
    $pie = templateStaff();
    $template = toolingTemplate();
    $project = templateProject($pie);
    $this->actingAs($pie)->post(route('projects.stage-templates.apply', $project), ['template_id' => $template->id, 'mode' => 'replace', 'start_date' => '2026-12-01']);

    $this->actingAs($pie)->post(route('projects.stage-templates.reschedule', $project), ['start_date' => '2027-02-01'])->assertRedirect();

    $stages = $project->stages()->orderBy('sort_order')->get();
    expect($stages[0]->plan_start->toDateString())->toBe('2027-02-01')
        ->and($stages[1]->plan_end->toDateString())->toBe('2027-02-06')
        ->and($stages[2]->plan_start->toDateString())->toBe('2027-02-02')
        ->and($project->fresh()->start_date->toDateString())->toBe('2027-02-01');
});

test('a project can be saved as a template and reloaded', function () {
    $pie = templateStaff();
    $template = toolingTemplate();
    $project = templateProject($pie);
    $this->actingAs($pie)->post(route('projects.stage-templates.apply', $project), ['template_id' => $template->id, 'mode' => 'replace', 'start_date' => '2026-12-01']);

    $this->actingAs($pie)->post(route('projects.stage-templates.save-from-project', $project), ['name' => 'My copy'])->assertRedirect();

    $copy = ProjectStageTemplate::where('name', 'My copy')->firstOrFail();
    expect($copy->stages)->toHaveCount(4)
        ->and($copy->stages[1]['days'])->toBe(5)
        ->and($copy->stages[2]['par'])->toBeTrue()
        ->and($copy->owner_name)->toBe($pie->name);
});

test('manage templates saves the whole list: update, create and delete', function () {
    $pie = templateStaff();
    $keep = toolingTemplate();
    $drop = ProjectStageTemplate::create(['name' => 'Drop me', 'stages' => []]);

    $this->actingAs($pie)->put(route('projects.stage-templates.save'), ['templates' => [
        ['id' => $keep->id, 'name' => 'Renamed', 'category' => 'Tooling NPD', 'stages' => [['name' => 'Only stage', 'pic' => 'A', 'days' => 4, 'par' => false]]],
        ['name' => 'Brand new', 'stages' => [['name' => 'S1', 'days' => 2]]],
    ]])->assertRedirect();

    expect(ProjectStageTemplate::whereKey($drop->id)->exists())->toBeFalse()
        ->and($keep->fresh()->name)->toBe('Renamed')
        ->and($keep->fresh()->stages)->toHaveCount(1)
        ->and(ProjectStageTemplate::where('name', 'Brand new')->exists())->toBeTrue();
});

test('viewers cannot use or manage templates, and bad input is rejected', function () {
    $viewer = User::factory()->create(['role' => 'Viewer', 'department' => 'QA']);
    $pie = templateStaff();
    $template = toolingTemplate();
    $project = templateProject($pie, ['category' => 'X']);

    $this->actingAs($viewer)->post(route('projects.stage-templates.apply', $project), ['template_id' => $template->id, 'mode' => 'insert', 'start_date' => '2026-12-01'])->assertForbidden();
    $this->actingAs($viewer)->put(route('projects.stage-templates.save'), ['templates' => []])->assertForbidden();

    $this->actingAs($pie)->post(route('projects.stage-templates.apply', $project), ['template_id' => 999999, 'mode' => 'insert', 'start_date' => '2026-12-01'])->assertSessionHasErrors('template_id');
    $this->actingAs($pie)->post(route('projects.stage-templates.apply', $project), ['template_id' => $template->id, 'mode' => 'nope', 'start_date' => '2026-12-01'])->assertSessionHasErrors('mode');
    $this->actingAs($pie)->put(route('projects.stage-templates.save'), ['templates' => [['name' => '', 'stages' => []]]])->assertSessionHasErrors('templates.0.name');
});

test('the project page offers templates, the related tooling banner and the can flag', function () {
    $pie = templateStaff();
    toolingTemplate();
    $tooling = Tooling::create(['npd_no' => '1146/NPD', 'product_name' => 'Rose', 'status' => ToolingOptions::STATUS_APPROVED, 'need_invest' => 'YES', 'pi_owner_user_id' => $pie->id]);
    $project = templateProject($pie, ['budget' => 1000]);
    $tooling->update(['project_id' => $project->id]);

    $this->actingAs($pie)->get(route('projects.show', $project))->assertOk()
        ->assertInertia(fn ($page) => $page->component('projects/show')
            ->has('stageTemplates', 1)
            ->where('tooling.npd_no', '1146/NPD')
            ->where('can.manageTemplates', true));
});

test('stages can be moved up and down, even when imported rows share a sort order', function () {
    $pie = templateStaff();
    $project = templateProject($pie);
    foreach (['A', 'B', 'C'] as $name) {
        $project->stages()->create(['name' => $name, 'sort_order' => 1, 'status' => 'Not Started', 'progress' => 0]);
    }
    $c = $project->stages()->where('name', 'C')->firstOrFail();

    $this->actingAs($pie)->post(route('projects.stages.move', [$project, $c]), ['direction' => 'up'])->assertRedirect();
    expect($project->stages()->pluck('name')->all())->toBe(['A', 'C', 'B']);

    $this->actingAs($pie)->post(route('projects.stages.move', [$project, $c]), ['direction' => 'down'])->assertRedirect();
    $this->actingAs($pie)->post(route('projects.stages.move', [$project, $c]), ['direction' => 'down'])->assertRedirect();
    expect($project->stages()->pluck('name')->all())->toBe(['A', 'B', 'C']);

    $this->actingAs($pie)->post(route('projects.stages.move', [$project, $c]), ['direction' => 'sideways'])->assertSessionHasErrors('direction');
    $this->actingAs(User::factory()->create(['role' => 'Viewer', 'department' => 'QA']))
        ->post(route('projects.stages.move', [$project, $c]), ['direction' => 'up'])->assertForbidden();
});

test('stages can be reordered by drag and drop with the full new order', function () {
    $pie = templateStaff();
    $project = templateProject($pie);
    foreach (['A', 'B', 'C'] as $i => $name) {
        $project->stages()->create(['name' => $name, 'sort_order' => $i + 1, 'status' => 'Not Started', 'progress' => 0]);
    }
    [$a, $b, $c] = $project->stages()->orderBy('sort_order')->pluck('id')->all();

    $this->actingAs($pie)->post(route('projects.stages.reorder', $project), ['order' => [$c, $a, $b]])->assertRedirect();
    expect($project->stages()->orderBy('sort_order')->pluck('name')->all())->toBe(['C', 'A', 'B']);

    $this->actingAs($pie)->post(route('projects.stages.reorder', $project), ['order' => 'nope'])->assertSessionHasErrors('order');
    $this->actingAs(User::factory()->create(['role' => 'Viewer', 'department' => 'QA']))
        ->post(route('projects.stages.reorder', $project), ['order' => [$a, $b, $c]])->assertForbidden();
});
