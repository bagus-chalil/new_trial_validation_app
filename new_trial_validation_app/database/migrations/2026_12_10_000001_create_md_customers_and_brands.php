<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer master (the company that orders, e.g. PT Avo Innovation Technology) and
 * Brand master (what it sells, e.g. Avoskin): two different things.
 *
 * Additive only. The company code is NOT unique (a few companies share one, e.g.
 * KKI-FIT), so a customer is identified by its id; the IM number still uses the code.
 * Existing free-text customer columns stay untouched; forms gain a separate `brand`.
 */
return new class extends Migration
{
    /** Tables that gain a nullable `brand` column next to their customer / client text. */
    private const BRAND_TABLES = ['vd_im_numbers', 'vd_im_masters', 'vd_im_revisions', 'vd_assessments', 'vd_qco_numbers'];

    public function up(): void
    {
        if (! Schema::hasTable('md_customers')) {
            Schema::create('md_customers', function (Blueprint $table) {
                $table->id();
                // Company code, 3 letters mostly (AIT, BHM...). Not unique.
                $table->string('code', 20)->index();
                $table->string('name', 200)->unique();
                // iERP customer number (10147...), when known.
                $table->string('customer_code', 20)->nullable()->index();
                $table->string('category', 60)->nullable();
                $table->boolean('is_active')->default(true);
                // import, manual
                $table->string('source', 20)->default('manual');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('md_brands')) {
            Schema::create('md_brands', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('name', 150);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['customer_id', 'name'], 'uq_md_brands_customer_name');
            });
        }

        foreach (self::BRAND_TABLES as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'brand')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->string('brand', 150)->nullable();
                });
            }
        }

        // Codes already issued for IM numbers keep working: carry them over as customers.
        if (Schema::hasTable('vd_im_brand_codes')) {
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
        }
    }

    public function down(): void
    {
        foreach (self::BRAND_TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'brand')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('brand'));
            }
        }
        Schema::dropIfExists('md_brands');
        Schema::dropIfExists('md_customers');
    }
};
