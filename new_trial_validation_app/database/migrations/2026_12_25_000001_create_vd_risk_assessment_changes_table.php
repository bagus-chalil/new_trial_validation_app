<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Journey phase 4: changes recorded on a Risk Assessment after it was
 * final (formula / PM / tooling). Each row reopens the assessment and sends the
 * impacted department cards back for review. Additive table, no foreign keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_risk_assessment_changes')) {
            Schema::create('vd_risk_assessment_changes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('risk_assessment_id');
                $table->unsignedBigInteger('case_id');
                $table->string('change_type', 12); // formula | pm | tooling
                $table->text('note');
                $table->json('impacted_depts'); // cards sent back for review
                $table->string('previous_final_risk', 8)->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable();
                $table->dateTime('recorded_at');
                $table->timestamps();
                $table->index(['risk_assessment_id', 'recorded_at'], 'idx_vd_ra_changes');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vd_risk_assessment_changes');
    }
};
