<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback: PIE creates a Mixing, RNI checks it (OK or "Need Revision
 * RNI" with a comment and images) before it goes to department review.
 * Additive only: the plan chosen by PIE (departments) waits on the record until
 * RNI says OK.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_mixings')) {
            return;
        }

        Schema::table('vd_mixings', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_mixings', 'planned_departments')) {
                $table->text('planned_departments')->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'rni_check_comment')) {
                $table->text('rni_check_comment')->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'rni_checked_by')) {
                $table->string('rni_checked_by', 150)->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'rni_checked_at')) {
                $table->dateTime('rni_checked_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Never drop columns of vd_* records from a migration.
    }
};
