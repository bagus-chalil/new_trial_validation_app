<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase order discount (percentage or fixed amount), mirroring the Project
 * Tracking app's `discount` / `discountType` fields. Additive and guarded; the
 * discount is taken off the sub total before tax.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_purchase_orders')) {
            return;
        }

        Schema::table('pm_purchase_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('pm_purchase_orders', 'discount')) {
                $table->decimal('discount', 15, 2)->default(0)->after('tax_percent');
            }
            if (! Schema::hasColumn('pm_purchase_orders', 'discount_type')) {
                $table->string('discount_type', 10)->default('pct')->after('discount');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_purchase_orders')) {
            return;
        }

        Schema::table('pm_purchase_orders', function (Blueprint $table) {
            foreach (['discount_type', 'discount'] as $column) {
                if (Schema::hasColumn('pm_purchase_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
