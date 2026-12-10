<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Journey formal number (PJ-NPD-2612-001) next to the old case_no
 * (VAL-NPD-2612-001), which stays as the alias. Additive and nullable: old
 * Cases show their case_no until `validation:backfill-journey-numbers` runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_cases') || Schema::hasColumn('vd_cases', 'journey_no')) {
            return;
        }

        Schema::table('vd_cases', function (Blueprint $table) {
            $table->string('journey_no', 40)->nullable()->unique('uq_vd_cases_journey_no');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('vd_cases') && Schema::hasColumn('vd_cases', 'journey_no')) {
            Schema::table('vd_cases', function (Blueprint $table) {
                $table->dropUnique('uq_vd_cases_journey_no');
                $table->dropColumn('journey_no');
            });
        }
    }
};
