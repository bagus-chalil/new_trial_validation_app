<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Improvement now comes in three kinds: `self` (PIE opens a Project directly,
 * mirrored here), `other_department` (a request PIE approves or rejects) and
 * `trial` (raised from a trial report). Additive only: old rows default to
 * `other_department`, which is what they were. Also seeds the `improvement_type`
 * master so the form's "Jenis" is a dropdown instead of free text.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_improvements')) {
            Schema::table('pm_improvements', function (Blueprint $table) {
                if (! Schema::hasColumn('pm_improvements', 'source')) {
                    $table->string('source', 20)->default('other_department')->after('type');
                    $table->index('source', 'idx_pm_improvements_source');
                }
                if (! Schema::hasColumn('pm_improvements', 'source_trial_id')) {
                    $table->unsignedBigInteger('source_trial_id')->nullable()->after('source');
                }
            });
        }

        if (Schema::hasTable('master_options')) {
            $now = Carbon::now();
            foreach ([['Saving MP', 1], ['Quality', 2], ['Efisiensi proses', 3], ['Lainnya', 4]] as [$name, $sort]) {
                $exists = DB::table('master_options')->where('type', 'improvement_type')->where('name', $name)->exists();
                if (! $exists) {
                    $row = ['type' => 'improvement_type', 'name' => $name, 'sort_order' => $sort, 'is_active' => 1];
                    if (Schema::hasColumn('master_options', 'created_at')) {
                        $row['created_at'] = $now;
                    }
                    DB::table('master_options')->insert($row);
                }
            }
        }
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped from the shared database.
    }
};
