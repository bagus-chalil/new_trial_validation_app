<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 7c: the IM rules pinned to each IPC batch (snapshot), the rule
 * outcomes (PASS / FAIL / REVIEW) with QC confirmation, and an audit trail of snapshot / confirmation /
 * QA disposition events. Additive only. `im_revision_id` is the Trial Validation row id kept as plain
 * data (no cross-DB foreign key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ipc_batch_im_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ipc_batch_id')->unique()->constrained('ipc_batches')->cascadeOnDelete();
            $table->unsignedBigInteger('im_revision_id')->nullable();
            $table->string('fg_code', 60);
            $table->string('im_number', 255);
            $table->unsignedSmallInteger('revision_no');
            $table->date('effective_from')->nullable();
            $table->json('payload');
            $table->foreignId('captured_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('captured_at');
            $table->timestamps();
        });

        Schema::create('ipc_batch_im_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ipc_batch_id')->constrained('ipc_batches')->cascadeOnDelete();
            $table->string('rule_key', 40);
            $table->string('label', 150);
            $table->string('outcome', 10);
            $table->string('expected', 255)->nullable();
            $table->string('actual', 255)->nullable();
            $table->text('detail')->nullable();
            // QC confirmation: only valid while it was given for the outcome that is still current.
            $table->string('confirmed_decision', 10)->nullable();
            $table->string('confirmed_for_outcome', 10)->nullable();
            $table->text('confirmed_reason')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('evaluated_at');
            $table->timestamps();

            $table->unique(['ipc_batch_id', 'rule_key']);
        });

        Schema::create('ipc_batch_im_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ipc_batch_id')->constrained('ipc_batches')->cascadeOnDelete();
            // snapshot_taken, outcome_confirmed, disposition_keep, disposition_switch
            $table->string('event', 30);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ipc_batch_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ipc_batch_im_events');
        Schema::dropIfExists('ipc_batch_im_outcomes');
        Schema::dropIfExists('ipc_batch_im_snapshots');
    }
};
