<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The project code was a free text field for a while, so some projects were
     * saved without a code or with one already in use (two PRJ-042). The oldest
     * project keeps its code; blank and repeated ones get the next number, in
     * the order the projects were made. Deleted projects are left alone. Every
     * change is written to the project's own history. Safe to run again.
     */
    public function up(): void
    {
        if (! Schema::hasTable('pm_projects')) {
            return;
        }

        DB::transaction(function (): void {
            $projects = DB::table('pm_projects')->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get(['id', 'code', 'name']);

            $highest = $projects
                ->map(fn ($p) => preg_match('/^PRJ-(\d+)$/', trim((string) $p->code), $m) ? (int) $m[1] : 0)
                ->max() ?? 0;

            $used = [];

            foreach ($projects as $project) {
                $code = strtoupper(trim((string) $project->code));

                if ($code !== '' && ! isset($used[$code])) {
                    $used[$code] = true;

                    continue;
                }

                $new = sprintf('PRJ-%03d', ++$highest);
                $used[$new] = true;

                DB::table('pm_projects')->where('id', $project->id)->update(['code' => $new]);

                if (Schema::hasTable('activity_logs')) {
                    DB::table('activity_logs')->insert([
                        'user_name' => 'System',
                        'action' => 'UPDATE',
                        'module' => 'PROJECT',
                        'record_id' => (string) $project->id,
                        'record_label' => mb_substr((string) $project->name, 0, 190),
                        'old_data' => json_encode(['code' => $project->code]),
                        'new_data' => json_encode(['code' => $new]),
                        'created_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Not reversed: the old values were blank or duplicates. They are kept in activity_logs.
    }
};
