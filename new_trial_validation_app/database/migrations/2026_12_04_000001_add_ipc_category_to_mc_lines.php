<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 7a: the Machine Master is the single place where
 * production lines are maintained, also for IPC. `ipc_category` says how IPC
 * uses the line (Filling / Fillpack / Packing); null = not an IPC line. ipc_app
 * reads it (read-only) and syncs its own master_lines from it. Additive,
 * hasColumn-guarded, nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mc_lines') && ! Schema::hasColumn('mc_lines', 'ipc_category')) {
            Schema::table('mc_lines', function (Blueprint $table) {
                $table->string('ipc_category', 20)->nullable()->after('category')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mc_lines') && Schema::hasColumn('mc_lines', 'ipc_category')) {
            Schema::table('mc_lines', function (Blueprint $table) {
                $table->dropIndex(['ipc_category']);
                $table->dropColumn('ipc_category');
            });
        }
    }
};
