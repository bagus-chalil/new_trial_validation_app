<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trial Validation v2.0 Tahap 8a (user feedback "Fase 3", see
 * ../../TRIAL_VALIDATION_V2_PLAN.md 8.32): new side tables only. Additive,
 * hasTable-guarded, no foreign keys, nothing altered on trials_header or on
 * any existing table. Never dropped from a migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Client decision per trial (axis 2 of the trial result), filled by RNI.
        if (! Schema::hasTable('vd_trial_client_decisions')) {
            Schema::create('vd_trial_client_decisions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trial_id')->unique();
                // OK, NOT OK
                $table->string('decision', 10);
                $table->text('note')->nullable();
                $table->unsignedBigInteger('decided_by_user_id')->nullable();
                $table->string('decided_by_name', 150)->default('');
                $table->dateTime('decided_at')->nullable();
                $table->timestamps();
            });
        }

        // Why an attempt had to be repeated (Excel IN sheet) + 5W when it failed.
        if (! Schema::hasTable('vd_attempt_reasons')) {
            Schema::create('vd_attempt_reasons', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('trial_id')->unique();
                // pm_improvement, internal_improvement, machine_unsuccessful, other
                $table->string('category', 30)->index();
                $table->string('detail', 500)->default('');
                // {what, why, who, when, where}: required when the result is Fail.
                $table->json('five_w')->nullable();
                $table->unsignedBigInteger('saved_by_user_id')->nullable();
                $table->string('saved_by_name', 150)->default('');
                $table->timestamps();
            });
        }

        // Manual Case status from the Excel (HOLD, PO CANCEL, PM/Bulk not ready).
        // All other statuses are derived from the trials, never stored.
        if (! Schema::hasTable('vd_case_statuses')) {
            Schema::create('vd_case_statuses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('case_id')->unique();
                // hold, po_cancel, pm_not_ready, bulk_not_ready
                $table->string('status', 20)->index();
                $table->string('note', 500)->default('');
                $table->unsignedBigInteger('set_by_user_id')->nullable();
                $table->string('set_by_name', 150)->default('');
                $table->timestamps();
            });
        }

        // Improvement judged before vs after, per aspect (sheet "Improvement").
        if (! Schema::hasTable('vd_improvement_evaluations')) {
            Schema::create('vd_improvement_evaluations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('improvement_id')->index();
                // quality, productivity
                $table->string('aspect', 15);
                $table->text('before_condition')->nullable();
                $table->text('improvement')->nullable();
                $table->text('after_condition')->nullable();
                $table->date('trial_date')->nullable();
                $table->unsignedBigInteger('trial_id')->nullable();
                $table->unsignedBigInteger('saved_by_user_id')->nullable();
                $table->timestamps();

                $table->unique(['improvement_id', 'aspect'], 'uq_vd_improvement_evaluations');
            });
        }

        // Assessment fields v2.0 adds without altering vd_assessments.
        if (! Schema::hasTable('vd_assessment_extras')) {
            Schema::create('vd_assessment_extras', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('assessment_id')->unique();
                // Natural key into md_finished_goods; required for Medium/High risk.
                $table->string('fg_code', 60)->nullable()->index();
                // SKU name as agreed in the validation meeting.
                $table->string('sku_name', 255)->default('');
                $table->timestamps();
            });
        }

        // PM codes and Bulk codes chosen on an Assessment (md_* natural keys).
        if (! Schema::hasTable('vd_assessment_items')) {
            Schema::create('vd_assessment_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('assessment_id')->index();
                // pm, bulk
                $table->string('kind', 5);
                $table->string('code', 60);
                $table->timestamps();

                $table->unique(['assessment_id', 'kind', 'code'], 'uq_vd_assessment_items');
            });
        }
    }

    public function down(): void
    {
        // Never drop vd_* tables from a migration.
    }
};
