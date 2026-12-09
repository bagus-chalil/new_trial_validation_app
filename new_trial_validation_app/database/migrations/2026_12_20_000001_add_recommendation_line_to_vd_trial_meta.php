<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #6: Recommendation Line moves from the Assessment to the
 * trial report form. Stored in the vd_trial_meta side table (trials_header is
 * never altered). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_trial_meta')) {
            return;
        }

        Schema::table('vd_trial_meta', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_trial_meta', 'recommendation_line')) {
                $table->string('recommendation_line', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
