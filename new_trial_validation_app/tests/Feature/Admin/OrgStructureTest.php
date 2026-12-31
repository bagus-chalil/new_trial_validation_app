<?php

use App\Models\ActivityLog;
use App\Models\MasterOption;
use App\Models\OrgUnit;
use App\Models\User;
use App\Services\Org\OrgDirectoryMatcher;
use App\Services\Org\OrgStructure;
use App\Services\Projects\ToolingWorkflow;
use Illuminate\Support\Facades\DB;

/** A made-up staff list; the real one is personal data and not in the repository. */
beforeEach(function () {
    $this->directory = tempnam(sys_get_temp_dir(), 'org');
    file_put_contents($this->directory, json_encode([
        ['RNI', 'SKIN CARE', 'Sun, Cream & Emulsion', 'Melati Kusuma Test', 'Melati'],
        ['RNI', 'MAKE UP', 'Base & Eye', 'Kenanga Putri Test', 'Kenanga'],
        ['ADM', 'F&A', 'Tax', 'Cempaka Wulan Test', 'Cempaka'],
        ['PRD', 'PIE', 'PE', 'Dahlia Sari Test', 'Dahlia'],
        ['SCM', 'PUR', '', 'Dahlia Ayu Test', 'Ayu'],
    ]));
    config(['org.directory' => $this->directory]);
});

afterEach(fn () => @unlink($this->directory));

function orgUnit(string ...$names): int
{
    $id = app(OrgStructure::class)->idByNames(array_values($names));
    expect($id)->not->toBeNull();

    return (int) $id;
}

/** Somebody the way the account looked before the structure existed. */
function unplacedUser(array $attributes): User
{
    return User::factory()->create(['role' => 'Staff', 'review_unit' => null, ...$attributes]);
}

function runOrgMigration(string $file): void
{
    (require database_path("migrations/{$file}.php"))->up();
}

/** @return array<string, mixed> */
function userForm(User $user, array $changes = []): array
{
    return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'password' => '', 'role' => $user->role, ...$changes];
}

test('the seeded structure is Division > Team > Part with the teams of the HR workbook', function () {
    $org = app(OrgStructure::class);

    expect($org->units()->where('level', 'division')->pluck('name')->sort()->values()->all())
        ->toBe(['ADM', 'KKI', 'MKT & BD', 'PRD', 'QAC', 'RNI', 'SCM'])
        ->and($org->teamNames())->toHaveCount(28)
        ->and($org->teamNames())->toContain('SKIN CARE', 'MAKE UP', 'PRNI', 'PIE', 'PPIC', 'QA', 'QC', 'MKT1', 'MKT2', 'MKT3');
});

test('every division and team carries its VendorHub id, parts do not', function () {
    $units = app(OrgStructure::class)->units();

    foreach (['division' => 'vendorhub.it_areas', 'team' => 'vendorhub.it_departments'] as $level => $system) {
        $rows = $units->where('level', $level);
        expect($rows->whereNull('source_code'))->toBeEmpty()
            ->and($rows->pluck('source_system')->unique()->values()->all())->toBe([$system])
            ->and($rows->pluck('source_code')->unique())->toHaveCount($rows->count());
    }
    expect($units->where('level', 'part')->whereNotNull('source_code'))->toBeEmpty()
        ->and($units->get(orgUnit('RNI', 'SKIN CARE'))->source_code)->toBe('30');
});

test('a team right set on a division reaches every team and part below it', function () {
    $org = app(OrgStructure::class);

    expect($org->workTeam(orgUnit('RNI', 'SKIN CARE')))->toBe('RNI')
        ->and($org->workTeam(orgUnit('RNI', 'MAKE UP')))->toBe('RNI')
        ->and($org->workTeam(orgUnit('PRD', 'PIE')))->toBe('PIE')
        ->and($org->workTeam(orgUnit('PRD', 'MIXING')))->toBe('PROD')
        ->and($org->workTeam(orgUnit('QAC', 'QA')))->toBe('QAC')
        ->and($org->workTeam(orgUnit('QAC', 'QC')))->toBeNull()
        ->and($org->workTeam(orgUnit('ADM', 'F&A')))->toBeNull();

    foreach ($org->units()->where('level', 'part') as $part) {
        $path = $org->path($part->id);
        if ($path[0]->name === 'RNI') {
            expect($org->workTeam($part->id))->toBe('RNI');
        }
        if ($path[0]->name === 'PRD' && $path[1]->name === 'PROD') {
            expect($org->workTeam($part->id))->toBe('PROD');
        }
    }
});

test('RNI people from Skin Care fill in the RNI part of a check tooling, production Skin Care does not', function () {
    $formulator = User::factory()->create(['role' => 'Staff', 'department' => 'SKIN CARE', 'org_unit_id' => orgUnit('RNI', 'SKIN CARE')]);
    $partId = app(OrgStructure::class)->units()
        ->first(fn (OrgUnit $u) => $u->level === 'part' && strtoupper($u->name) === 'SKIN CARE')?->id;
    expect($partId)->not->toBeNull();
    $operator = User::factory()->create(['role' => 'Staff', 'department' => 'PROD', 'org_unit_id' => $partId]);

    expect(ToolingWorkflow::rolesFor($formulator))->toBe(['rni'])
        ->and(ToolingWorkflow::rolesFor($operator))->toBe(['production'])
        ->and(User::query()->inWorkTeam('RNI')->pluck('id')->all())->toBe([$formulator->id])
        ->and(User::query()->inWorkTeam('PROD')->pluck('id')->all())->toBe([$operator->id]);
});

test('the migration places the RNI account that could not sign and leaves its role and review team alone', function () {
    $person = collect((new OrgDirectoryMatcher)->people())
        ->first(fn (array $p) => $p[0] === 'RNI' && $p[1] === 'SKIN CARE' && $p[2] !== '' && str_word_count($p[3]) > 1);
    $user = unplacedUser(['name' => $person[3], 'email' => 'someone@cosmax.com', 'department' => 'SKIN CARE']);
    expect(ToolingWorkflow::rolesFor($user))->toBe([]);

    runOrgMigration('2027_01_09_000003_place_users_in_org_units');

    $user->refresh();
    expect(ToolingWorkflow::rolesFor($user))->toBe(['rni'])
        ->and($user->org_unit_id)->toBe(orgUnit($person[0], $person[1], $person[2]))
        ->and($user->department)->toBe('SKIN CARE')
        ->and($user->role)->toBe('Staff')
        ->and($user->review_unit)->toBeNull()
        ->and(ActivityLog::where('action', 'ORG_MAPPING')->where('record_id', (string) $user->id)->count())->toBe(1);
});

test('the migration never takes a team away and never guesses who somebody is', function () {
    $admOnly = collect((new OrgDirectoryMatcher)->people())->first(fn (array $p) => $p[0] === 'ADM' && str_word_count($p[3]) > 1);
    $conflict = unplacedUser(['name' => $admOnly[3], 'email' => 'a@cosmax.com', 'department' => 'PRNI']);
    $unknown = unplacedUser(['name' => 'Qwxz Unknownperson', 'email' => 'b@cosmax.com', 'department' => 'PIE']);
    $demo = unplacedUser(['name' => $admOnly[3], 'email' => 'demo@local.test', 'department' => null]);

    runOrgMigration('2027_01_09_000003_place_users_in_org_units');

    foreach ([$conflict, $demo] as $user) {
        expect($user->refresh()->org_unit_id)->toBeNull();
    }
    expect($conflict->workTeams())->toBe(['PRNI'])->and($unknown->refresh()->org_unit_id)->toBe(orgUnit('PRD', 'PIE'))->and($unknown->workTeams())->toBe(['PIE']);
});

test('without the staff list an account is placed by its department, never into a guessed part', function () {
    config(['org.directory' => 'none']);
    $skinCare = unplacedUser(['department' => 'SKIN CARE']);
    $rni = unplacedUser(['department' => 'RNI']);
    $qac = unplacedUser(['department' => 'QAC']);
    $oldMarketing = unplacedUser(['department' => 'MKT']);
    $partName = unplacedUser(['department' => 'Fragrance']);

    runOrgMigration('2027_01_09_000003_place_users_in_org_units');

    expect($skinCare->refresh()->org_unit_id)->toBe(orgUnit('RNI', 'SKIN CARE'))
        ->and(ToolingWorkflow::rolesFor($skinCare))->toBe(['rni'])
        ->and($rni->refresh()->org_unit_id)->toBe(orgUnit('RNI'))
        // QAC the division gives no rights, so this account keeps its own.
        ->and($qac->refresh()->org_unit_id)->toBeNull()->and($qac->workTeams())->toBe(['QAC'])
        ->and($oldMarketing->refresh()->org_unit_id)->toBeNull()
        ->and($partName->refresh()->org_unit_id)->toBeNull();
});

test('a lone first name only matches inside the team the account already belongs to', function () {
    $matcher = new OrgDirectoryMatcher;
    $org = app(OrgStructure::class);
    $teamOf = fn (array $p) => $org->workTeam($org->idByNames([$p[0], $p[1], $p[2]]));
    $first = fn (array $p) => strtolower(explode(' ', $p[3])[0]);
    $person = collect($matcher->people())->first(fn (array $p) => $p[1] === 'PIE' && preg_match('/^[a-z]{4,}$/', $first($p)));

    expect($matcher->find($first($person), $first($person).'@cosmax.com', null, null, $teamOf))->toBeNull()
        ->and($matcher->find($first($person), $first($person).'@cosmax.com', 'PIE', null, $teamOf)[1] ?? null)->toBe('PIE');
});

test('the role migration keeps the value that decided the rights, in generic words', function () {
    $make = function (string $role, ?string $appRole): User {
        $user = User::factory()->create(['department' => null]);
        DB::table('users')->where('id', $user->id)->update(['role' => $role, 'app_role' => $appRole]);

        return $user;
    };
    $cases = [
        [$make('Viewer', 'Staff'), 'Staff'],
        [$make('Manager QAC', null), 'Manager'],
        [$make('Team Leader', 'Manager'), 'Manager'],
        [$make('RNI', null), 'Reviewer'],
        [$make('Super Admin', 'Admin'), 'Admin'],
        [$make('Custom Role', null), 'Custom Role'],
    ];

    runOrgMigration('2027_01_09_000002_make_users_role_the_only_role');

    foreach ($cases as [$user, $expected]) {
        expect($user->refresh()->role)->toBe($expected)->and($user->app_role)->toBe($expected);
    }
    expect(ActivityLog::where('action', 'UNIFY_ROLE')->where('record_id', (string) $cases[0][0]->id)->value('old_data'))->toContain('Viewer');
});

test('saving a role always keeps both columns equal', function () {
    $user = User::factory()->create(['role' => 'Staff']);
    $user->role = 'Viewer';
    $user->save();

    expect($user->refresh()->app_role)->toBe('Viewer')->and($user->isStaff())->toBeFalse();
});

test('super admin sees four tabs on one page, a plain admin only the accounts', function () {
    $this->actingAs(User::factory()->create(['role' => 'Super Admin']));
    foreach (['users' => 'users', 'structure' => 'workTeams', 'reviewers' => 'reviewerDepartments', 'permissions' => 'draftTrials'] as $tab => $prop) {
        $this->get(route('admin.users.index', ['tab' => $tab]))->assertInertia(fn ($page) => $page
            ->component('admin/users/index')->where('tab', $tab)->where('canManageRights', true)->has($prop));
    }

    $this->actingAs(User::factory()->create(['role' => 'Admin']))->get(route('admin.users.index', ['tab' => 'structure']))
        ->assertInertia(fn ($page) => $page->where('tab', 'users')->where('canManageRights', false)->where('canChangeRights', false)->missing('workTeams'));
});

test('role, organisation and review team are saved together from one form', function () {
    $this->actingAs(User::factory()->create(['role' => 'Super Admin']));
    $user = unplacedUser(['department' => null]);

    $this->post(route('admin.users.store'), userForm($user, ['org_unit_id' => orgUnit('RNI', 'MAKE UP'), 'review_team' => 'auto']))->assertSessionHasNoErrors();
    $user->refresh();
    expect($user->department)->toBe('MAKE UP')
        ->and($user->workTeams())->toBe(['RNI'])
        ->and($user->review_unit)->toBe('RNI')
        ->and($user->review_team_id)->toBe(MasterOption::where('type', 'reviewer_department')->where('name', 'RNI')->value('id'))
        ->and(ActivityLog::where('action', 'UPDATE_RIGHTS')->where('record_id', (string) $user->id)->exists())->toBeTrue();

    $this->post(route('admin.users.store'), userForm($user, ['review_team' => 'none']))->assertSessionHasNoErrors();
    expect($user->refresh()->review_unit)->toBeNull()->and($user->isReviewer())->toBeFalse()->and($user->workTeams())->toBe(['RNI']);

    // Taking the place away clears the department text too.
    $this->post(route('admin.users.store'), userForm($user, ['org_unit_id' => '']))->assertSessionHasNoErrors();
    expect($user->refresh()->department)->toBeNull()->and($user->workTeams())->toBe([]);
});

test('unknown role, unit or review team is refused', function () {
    $this->actingAs(User::factory()->create(['role' => 'Super Admin']));
    $user = unplacedUser([]);

    $this->post(route('admin.users.store'), userForm($user, ['role' => 'Nope', 'org_unit_id' => 999999, 'review_team' => '999999']))
        ->assertSessionHasErrors(['role', 'org_unit_id', 'review_team']);
});

test('only super admin changes the rights of an existing account, and never their own', function () {
    $superAdmin = User::factory()->create(['role' => 'Super Admin']);
    $user = unplacedUser(['department' => 'PIE']);

    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    $this->post(route('admin.users.store'), userForm($user, ['role' => 'Manager']))->assertSessionHasErrors('role');
    $this->post(route('admin.users.store'), userForm($user, ['org_unit_id' => orgUnit('RNI', 'SKIN CARE')]))->assertSessionHasErrors('role');
    expect($user->refresh()->role)->toBe('Staff')->and($user->org_unit_id)->toBeNull();

    // Name and password stay possible: the form doesn't send the rights then.
    $this->post(route('admin.users.store'), ['id' => $user->id, 'name' => 'New Name', 'email' => $user->email, 'password' => ''])->assertSessionHasNoErrors();
    expect($user->refresh()->name)->toBe('New Name')->and($user->department)->toBe('PIE');

    $this->actingAs($superAdmin)->post(route('admin.users.store'), userForm($superAdmin, ['role' => 'Viewer']))->assertSessionHasErrors('role');
    expect($superAdmin->refresh()->role)->toBe('Super Admin');
});

test('accounts without a place are counted, filtered and get a suggestion', function () {
    $this->actingAs(User::factory()->create(['role' => 'Super Admin', 'org_unit_id' => orgUnit('RNI')]));
    $person = collect((new OrgDirectoryMatcher)->people())->first(fn (array $p) => $p[0] === 'RNI' && $p[1] === 'MAKE UP' && str_word_count($p[3]) > 1);
    unplacedUser(['name' => $person[3], 'email' => 'x@cosmax.com', 'department' => null]);

    $this->get(route('admin.users.index', ['unmapped' => 1]))->assertInertia(fn ($page) => $page
        ->where('stats.unmapped', 1)
        ->has('users.data', 1)
        ->where('users.data.0.suggested_unit_id', orgUnit($person[0], $person[1], ...array_filter([$person[2]]))));
    $this->get(route('admin.users.index', ['unit' => orgUnit('RNI')]))->assertInertia(fn ($page) => $page->has('users.data', 1));
});

test('super admin adds, renames and removes units; a rename and a new team reach the people', function () {
    $this->actingAs(User::factory()->create(['role' => 'Super Admin']));
    $division = orgUnit('RNI');

    $this->post(route('admin.org-units.store'), ['parent_id' => $division, 'name' => 'FRAGRANCE'])->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.users.index', ['tab' => 'structure']));
    $unit = OrgUnit::where('name', 'FRAGRANCE')->firstOrFail();
    expect($unit->level)->toBe('team');

    $user = User::factory()->create(['role' => 'Staff', 'department' => 'FRAGRANCE', 'org_unit_id' => $unit->id, 'review_unit' => 'RNI']);
    app()->forgetScopedInstances();
    expect($user->workTeams())->toBe(['RNI']);

    $this->post(route('admin.org-units.store'), ['parent_id' => $division, 'name' => 'fragrance'])->assertSessionHasErrors('name');

    app()->forgetScopedInstances();
    $this->put(route('admin.org-units.update', $unit), ['name' => 'SCENT', 'work_team' => 'PIE'])->assertSessionHasNoErrors();
    app()->forgetScopedInstances();
    $user = User::findOrFail($user->id);
    expect($user->department)->toBe('SCENT')->and($user->workTeams())->toBe(['PIE'])->and($user->review_unit)->toBe('PIE');

    $this->delete(route('admin.org-units.destroy', $unit))->assertSessionHasErrors('org');
    $this->delete(route('admin.org-units.destroy', $division))->assertSessionHasErrors('org');
    $user->forceFill(['org_unit_id' => null])->save();
    $this->delete(route('admin.org-units.destroy', $unit))->assertSessionHasNoErrors();
    expect($unit->refresh()->deleted_at)->not->toBeNull();
});

test('a plain admin cannot touch the structure', function () {
    $this->actingAs(User::factory()->create(['role' => 'Admin']));
    $unit = OrgUnit::where('level', 'team')->firstOrFail();

    $this->post(route('admin.org-units.store'), ['name' => 'X'])->assertForbidden();
    $this->put(route('admin.org-units.update', $unit), ['name' => 'X'])->assertForbidden();
    $this->delete(route('admin.org-units.destroy', $unit))->assertForbidden();
});

test('the numbers, filters and rights history of the user page', function () {
    $this->actingAs($me = User::factory()->create(['role' => 'Super Admin', 'department' => 'IT']));
    $rni = User::factory()->create(['role' => 'Staff', 'department' => 'RNI']);
    User::factory()->create(['role' => 'Viewer', 'department' => 'PIE', 'is_active' => false]);

    $this->get(route('admin.users.index'))->assertInertia(fn ($page) => $page
        ->where('stats.total', 3)->where('stats.active', 2)->where('stats.inactive', 1)
        ->where('stats.teams.RNI', 1)->where('stats.roles.Viewer', 1)
        ->where('tabCounts.users', 3)->missing('history'));
    foreach ([['team' => 'RNI'], ['role' => 'Staff'], ['status' => 'active', 'role' => 'Staff']] as $filter) {
        $this->get(route('admin.users.index', $filter))->assertInertia(fn ($page) => $page->has('users.data', 1)->where('users.data.0.id', $rni->id));
    }

    $this->post(route('admin.users.store'), userForm($rni, ['role' => 'Manager']))->assertSessionHasNoErrors();
    $this->get(route('admin.users.index', ['person' => $rni->id]))->assertInertia(fn ($page) => $page
        ->reloadOnly('history', fn ($reload) => $reload
            ->has('history', 1)
            ->where('history.0.by', $me->name)
            ->where('history.0.changes', [['field' => 'role', 'from' => 'Staff', 'to' => 'Manager']])));
});

test('the app keeps working between copying the code and running the migration', function () {
    (require database_path('migrations/2027_01_09_000001_create_org_units_table.php'))->down();
    app(OrgStructure::class)->flush();
    $rni = User::factory()->create(['role' => 'Staff', 'department' => 'RNI']);

    expect(User::query()->inWorkTeam('RNI')->pluck('id')->all())->toBe([$rni->id])
        ->and(ToolingWorkflow::rolesFor($rni))->toBe(['rni']);
    $this->actingAs($rni)->get(route('dashboard'))->assertOk();
    $this->get(route('projects.toolings.index'))->assertOk();
});
