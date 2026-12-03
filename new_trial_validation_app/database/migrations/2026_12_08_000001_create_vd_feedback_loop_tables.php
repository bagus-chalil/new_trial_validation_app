<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 9: conditional quality feedback loop
 * (IPC deviation / NCR -> QAC assessment -> PIE improvement -> trial
 * revalidation -> QA IM revision, brief page 5). Conditional, never automatic:
 * a person opens a loop from an IPC FAIL / REVIEW outcome (or by hand) and
 * links or skips each step. Additive side tables only, hasTable guarded, no
 * foreign keys; the IPC batch is only a business-key reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_feedback_loops')) {
            Schema::create('vd_feedback_loops', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('case_id')->index();
                $table->string('fg_code', 60)->default('')->index();
                // ipc_fail, ipc_review, manual
                $table->string('trigger_type', 12)->default('manual');
                $table->string('ipc_batch_no', 120)->nullable();
                $table->text('trigger_note')->nullable();
                // Open, Closed
                $table->string('status', 8)->default('Open')->index();
                $table->unsignedBigInteger('opened_by_user_id')->nullable();
                $table->string('opened_by_name', 150)->default('');
                $table->dateTime('closed_at')->nullable();
                $table->string('closed_by_name', 150)->default('');
                $table->text('close_note')->nullable();
                $table->timestamps();
                $table->dateTime('deleted_at')->nullable();
            });
        }

        if (! Schema::hasTable('vd_feedback_loop_steps')) {
            Schema::create('vd_feedback_loop_steps', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('loop_id')->index();
                // assessment, improvement, revalidation, im_revision
                $table->string('step', 16);
                // done, skipped
                $table->string('state', 8);
                $table->string('ref_kind', 16)->nullable();
                $table->unsignedBigInteger('ref_id')->nullable();
                $table->text('note')->nullable();
                $table->unsignedBigInteger('set_by_user_id')->nullable();
                $table->string('set_by_name', 150)->default('');
                $table->timestamps();

                $table->unique(['loop_id', 'step'], 'uq_vd_feedback_loop_steps');
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: shared-schema side tables are never dropped from a migration.
    }
};
