<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Journey phase 2: Risk Assessment (QCO Light). One per Case, four
 * department cards (PRNI, RNI-Formulator, RNI-CT, PIE) filled in parallel,
 * each closed with Low / Medium / High, then one final conclusion. Additive
 * tables only, no foreign keys (same style as the other vd_* tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_risk_assessments')) {
            Schema::create('vd_risk_assessments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('case_id')->unique('uq_vd_risk_assessments_case');
                $table->string('status', 12)->default('open'); // open | final
                $table->string('final_risk', 8)->nullable(); // Low | Medium | High
                $table->text('final_trial_scope')->nullable();
                $table->text('final_note')->nullable();
                $table->string('confirmed_via', 12)->nullable(); // direct | meeting
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->dateTime('confirmed_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('vd_risk_assessment_depts')) {
            Schema::create('vd_risk_assessment_depts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('risk_assessment_id');
                $table->string('dept', 16); // prni | rni_formulator | rni_ct | pie
                $table->boolean('same_as_existing')->nullable();
                $table->string('existing_sku', 190)->nullable();
                $table->text('description')->nullable();
                $table->json('details')->nullable(); // department specific fields
                $table->text('trial_recommendation')->nullable();
                $table->string('risk', 8)->nullable(); // Low | Medium | High, set when closed
                $table->dateTime('closed_at')->nullable();
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['risk_assessment_id', 'dept'], 'uq_vd_ra_depts');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vd_risk_assessment_depts');
        Schema::dropIfExists('vd_risk_assessments');
    }
};
