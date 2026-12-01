<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 8b, D5: deleting a trial that already left
 * Draft needs approval. The request lives in its own side table (additive,
 * hasTable-guarded, no foreign keys); trials_header is never altered. A trial
 * with a Pending request shows the status "Pending delete" in lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_trial_delete_requests')) {
            Schema::create('vd_trial_delete_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trial_id')->index();
                $table->text('reason');
                // Pending, Approved, Rejected
                $table->string('status', 10)->default('Pending')->index();
                $table->unsignedBigInteger('requested_by_user_id')->nullable();
                $table->string('requested_by_name', 150)->default('');
                $table->unsignedBigInteger('decided_by_user_id')->nullable();
                $table->string('decided_by_name', 150)->default('');
                $table->text('decision_note')->nullable();
                $table->dateTime('decided_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Intentionally empty: shared-schema side tables are never dropped from a migration.
    }
};
