<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vd_assessments') && ! Schema::hasColumn('vd_assessments', 'validation_meeting_date')) {
            Schema::table('vd_assessments', function (Blueprint $table) {
                $table->date('validation_meeting_date')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vd_assessments', 'validation_meeting_date')) {
            Schema::table('vd_assessments', function (Blueprint $table) {
                $table->dropColumn('validation_meeting_date');
            });
        }
    }
};
