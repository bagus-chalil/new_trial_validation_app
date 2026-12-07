<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Piloting feedback v2.0, phase B (the part that doesn't wait on the user
 * mapping's answers). Additive only:
 *  - vd_assessment_extras.qty_po_text: PO quantity as typed ("5,000/sku");
 *    vd_assessments.qty_po keeps the number when the text reads as one.
 *  - vd_trial_meta.bulk_ready_na: the trial uses no new bulk, so its Bulk
 *    received date may stay empty at Submit for Review.
 * The Assessment PM / Bulk received dates reuse the vd_assessments columns
 * that already exist (pm_received_date, bulk_received_date, bulk_na).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vd_assessment_extras') && ! Schema::hasColumn('vd_assessment_extras', 'qty_po_text')) {
            Schema::table('vd_assessment_extras', function (Blueprint $table) {
                $table->string('qty_po_text', 60)->nullable()->after('sku_name');
            });
        }

        if (Schema::hasTable('vd_trial_meta') && ! Schema::hasColumn('vd_trial_meta', 'bulk_ready_na')) {
            Schema::table('vd_trial_meta', function (Blueprint $table) {
                $table->boolean('bulk_ready_na')->default(false)->after('bulk_ready_date');
            });
        }
    }

    public function down(): void
    {
        // Additive columns on shared v2.0 tables are never dropped by a migration.
    }
};
