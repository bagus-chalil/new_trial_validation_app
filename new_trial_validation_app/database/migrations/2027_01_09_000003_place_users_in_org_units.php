<?php

use App\Services\Org\OrgDirectoryMatcher;
use App\Services\Org\OrgStructure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts every account into the structure: by the HR staff list when that file is
 * on the server (Division / Team / Part), else by the team name the account
 * already has as department.
 *
 * Nobody loses rights here: when the answer is another team than the account
 * works for today, the account is left as it is and shows up under "Belum
 * dipetakan" on the user page, with the answer as a suggestion. Role and review team are never touched. Old values are kept in
 * activity_logs (module USER, ORG_MAPPING).
 */
return new class extends Migration
{
    public function up(): void
    {
        $org = app(OrgStructure::class);
        $org->flush();
        $matcher = new OrgDirectoryMatcher;

        $unitOf = fn (array $p): ?int => $org->idByNames([$p[0], $p[1], $p[2]]);

        $users = DB::table('users')->whereNull('org_unit_id')->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'department', 'review_unit']);

        foreach ($users as $user) {
            $person = $matcher->find((string) $user->name, (string) $user->email, $user->department, $user->review_unit, fn (array $p) => $org->workTeam($unitOf($p)));
            $unitId = $person === null ? $org->idByDepartment($user->department) : $unitOf($person);
            if ($unitId === null) {
                continue;
            }

            // The answer disagrees with the team the account works for today:
            // maybe a namesake, maybe a move. A person decides, not this script.
            $today = OrgStructure::teamFromCode($user->department);
            if ($today !== null && $today !== $org->workTeam($unitId) && ! in_array($user->role, ['Admin', 'Super Admin'], true)) {
                continue;
            }

            $department = $org->departmentName($unitId);
            DB::table('users')->where('id', $user->id)->update(['org_unit_id' => $unitId, 'department' => $department]);

            if (Schema::hasTable('activity_logs')) {
                DB::table('activity_logs')->insert([
                    'user_name' => 'System',
                    'user_role' => 'System',
                    'action' => 'ORG_MAPPING',
                    'module' => 'USER',
                    'record_id' => (string) $user->id,
                    'record_label' => $user->email,
                    'old_data' => json_encode(['department' => $user->department], JSON_UNESCAPED_UNICODE),
                    'new_data' => json_encode(['department' => $department, 'org_unit' => $org->label($unitId)], JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Mapping data only; the previous department is in activity_logs.
    }
};
