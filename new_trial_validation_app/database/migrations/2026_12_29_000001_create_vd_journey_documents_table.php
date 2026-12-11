<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product Journey: the two marketing documents that open a Journey, the
 * Formula Confirmation (FR.MKT.038) and the NPD Confirmation (FR.MKT.012).
 * The signed PDF is stored privately; a few key fields are kept for display.
 * Additive only: one new table, nothing existing is altered.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vd_journey_documents')) {
            return;
        }

        Schema::create('vd_journey_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('case_id')->index();
            $table->string('kind', 20); // formula | npd
            $table->date('doc_date')->nullable();
            $table->json('lab_numbers')->nullable();
            $table->string('cosmax_pic', 150)->default('');
            $table->string('client_pic', 150)->default('');
            $table->date('cosmax_signed_at')->nullable();
            $table->date('client_signed_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('file_name', 255);
            $table->string('stored_name', 120);
            $table->string('mime', 100)->default('application/pdf');
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $table->string('uploaded_by_name', 150)->default('');
            $table->timestamps();
            $table->dateTime('deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vd_journey_documents');
    }
};
