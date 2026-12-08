<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #12 (Fase D): a weekly plan that was not executed is
 * carried over to the next week. The origin plan stays as history
 * (carried_from_id), the reason says why it slipped. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_validation_plans')) {
            return;
        }

        Schema::table('vd_validation_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_validation_plans', 'carried_from_id')) {
                $table->unsignedBigInteger('carried_from_id')->nullable()->index();
            }
            if (! Schema::hasColumn('vd_validation_plans', 'carry_reason')) {
                $table->string('carry_reason', 255)->nullable();
            }
            if (! Schema::hasColumn('vd_validation_plans', 'carried_over_at')) {
                $table->dateTime('carried_over_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
