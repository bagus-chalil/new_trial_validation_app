<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Journey phase 9: the QCO form (FR.MKT.003, NPD) as the start of a
 * Journey. Additive only: one new table, nothing existing is altered. The
 * blocks that grow (PM BOM, certification, validation / manufacturing stage,
 * team approvals) are JSON so the form can follow the paper without new tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vd_qco_forms')) {
            return;
        }

        Schema::create('vd_qco_forms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('case_id')->unique();
            $table->string('qco_number', 30)->index();
            // BSTS / FT / DI
            $table->string('type_of_order', 10)->default('BSTS');
            $table->date('issue_date')->nullable();
            $table->string('mkt_staff_name', 150)->default('');
            $table->string('mkt_staff_email', 150)->default('');
            $table->string('team_leader_name', 150)->default('');
            $table->string('team_leader_email', 150)->default('');

            $table->string('client_name', 150)->default('');
            $table->string('client_code', 40)->default('');
            $table->string('pic_name', 150)->default('');
            $table->string('client_phone', 60)->default('');
            $table->string('client_email', 150)->default('');
            $table->string('business_type', 40)->default('');

            $table->string('brand', 150)->default('');
            $table->string('product_name', 255)->default('');
            // Central FG master code when the FG exists there; empty when typed by hand.
            $table->string('fg_code', 60)->nullable()->index();
            $table->string('product_type', 60)->default('');
            $table->string('packaging_type', 120)->default('');
            $table->string('netto_weight', 60)->default('');
            $table->string('order_qty', 60)->default('');
            $table->string('yearly_forecast', 60)->default('');
            $table->date('target_launching')->nullable();
            $table->string('destination', 120)->default('');
            $table->date('monthly_closing')->nullable();

            $table->json('pm_items')->nullable();
            $table->json('certifications')->nullable();
            $table->json('validation_stage')->nullable();
            $table->json('manufacturing_stage')->nullable();
            $table->json('category')->nullable();
            $table->json('approvals')->nullable();
            $table->json('final_status')->nullable();
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->string('created_by_name', 150)->default('');
            $table->timestamps();
            $table->dateTime('deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vd_qco_forms');
    }
};
