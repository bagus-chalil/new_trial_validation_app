<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Piloting feedback #8: the Assessment records a full Sales Date instead of
 * only a month. sales_month stays (filters, KPIs, QCO) and is derived from
 * the date on save. Old rows keep sales_date NULL (no invented day); the UI
 * and the Timeline fall back to the month. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_assessments')) {
            return;
        }

        Schema::table('vd_assessments', function (Blueprint $table) {
            if (! Schema::hasColumn('vd_assessments', 'sales_date')) {
                $table->date('sales_date')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive migration: nothing is dropped.
    }
};
