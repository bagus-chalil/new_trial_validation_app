<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Table audit 2026-12-11: `vd_im_brand_codes` is no longer read or written by
 * any code since IM numbers take their prefix from `md_customers`
 * (migration 2026_12_10_000001 copied the rows over). Any row that still has
 * no customer is copied once more before the table is dropped, so nothing is
 * lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vd_im_brand_codes')) {
            return;
        }

        if (Schema::hasTable('md_customers')) {
            $now = now();
            foreach (DB::table('vd_im_brand_codes')->get() as $old) {
                $name = trim((string) $old->name) !== '' ? trim((string) $old->name) : (string) $old->code;
                if (! DB::table('md_customers')->where('name', $name)->exists()) {
                    DB::table('md_customers')->insert([
                        'code' => (string) $old->code, 'name' => $name, 'is_active' => (bool) $old->is_active,
                        'source' => 'import', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        } elseif (DB::table('vd_im_brand_codes')->exists()) {
            // Nowhere to keep the rows: leave the table alone.
            return;
        }

        Schema::drop('vd_im_brand_codes');
    }

    public function down(): void
    {
        // The table held no data the app still uses; it is not recreated.
    }
};
