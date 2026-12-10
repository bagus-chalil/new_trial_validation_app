<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Product Journey phase 7: remembers the Risk Assessment trial scope a plan's
 * notes were filled from. While the notes still equal it, a changed scope may
 * refresh them; otherwise the plan is left alone and PPIC / PIE are told.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_validation_plans')) {
            return;
        }

        Schema::table('vd_validation_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_validation_plans', 'notes_scope')) {
                $table->text('notes_scope')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
