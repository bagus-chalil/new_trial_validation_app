<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The masters now hold the whole iERP item list (about 100k rows). EXPLAIN
 * showed a filesort over every WIP / Raw Material row for each page and a full
 * table scan for the "different type in iERP" / "not in iERP" filters, so:
 * one index per tab that matches its WHERE + ORDER BY, and one on the iERP
 * supply type of each editable master. Indexes only, no data change.
 */
return new class extends Migration
{
    private const MASTERS = ['md_finished_goods', 'md_bulks', 'md_packaging_materials'];

    public function up(): void
    {
        if (Schema::hasTable('md_ierp_items')) {
            Schema::table('md_ierp_items', function (Blueprint $table) {
                if (! Schema::hasIndex('md_ierp_items', ['supply_type', 'item_code'])) {
                    $table->index(['supply_type', 'item_code'], 'md_ierp_items_type_code_index');
                }
                // Covered by the left-most column of the index above.
                if (Schema::hasIndex('md_ierp_items', 'md_ierp_items_supply_type_index')) {
                    $table->dropIndex('md_ierp_items_supply_type_index');
                }
            });
        }

        foreach (self::MASTERS as $name) {
            if (! Schema::hasTable($name) || ! Schema::hasColumn($name, 'ierp_supply_type')) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasIndex($name, ['ierp_supply_type'])) {
                    $table->index('ierp_supply_type', $name.'_ierp_type_index');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::MASTERS as $name) {
            if (Schema::hasTable($name) && Schema::hasIndex($name, $name.'_ierp_type_index')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropIndex($name.'_ierp_type_index'));
            }
        }
        if (Schema::hasTable('md_ierp_items') && Schema::hasIndex('md_ierp_items', 'md_ierp_items_type_code_index')) {
            Schema::table('md_ierp_items', function (Blueprint $table) {
                $table->index('supply_type', 'md_ierp_items_supply_type_index');
                $table->dropIndex('md_ierp_items_type_code_index');
            });
        }
    }
};
