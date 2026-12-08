<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Piloting feedback #16 (Fase E): RNI follows up every 1st batch mixing after
 * it ran: result (Pass / Fail / Re-mix), whether the batch record changes and
 * the progress of that change. Additive only: nullable columns on the
 * v2.0-owned `vd_mixings` table (never trials_header), hasColumn-guarded.
 * Older rows keep NULL ("not recorded"); nothing is guessed for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_mixings')) {
            return;
        }

        Schema::table('vd_mixings', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_mixings', 'first_batch_result')) {
                $table->string('first_batch_result', 10)->nullable()->index();
            }
            if (! Schema::hasColumn('vd_mixings', 'br_change')) {
                $table->string('br_change', 15)->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'br_action_status')) {
                $table->string('br_action_status', 15)->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'br_action_done_date')) {
                $table->date('br_action_done_date')->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'first_batch_updated_by')) {
                $table->string('first_batch_updated_by', 191)->nullable();
            }
            if (! Schema::hasColumn('vd_mixings', 'first_batch_updated_at')) {
                $table->timestamp('first_batch_updated_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
