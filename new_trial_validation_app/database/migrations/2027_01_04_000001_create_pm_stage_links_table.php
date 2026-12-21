<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentation links per project stage (OneDrive / SharePoint), the old
 * Project Tracking "Dokumentasi" links. Additive, guarded like every pm_* table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_stage_links')) {
            return;
        }

        Schema::create('pm_stage_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->index();
            $table->unsignedBigInteger('stage_id')->index();
            $table->string('url', 1000);
            $table->string('description', 500);
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->string('created_by_name', 100)->default('');
            $table->timestamps();
            $table->dateTime('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_stage_links');
    }
};
