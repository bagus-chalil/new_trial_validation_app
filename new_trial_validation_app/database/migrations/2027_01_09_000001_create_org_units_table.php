<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company structure Division > Team > Part (HR workbook, October 2026) and
 * users.org_unit_id. The flat Department list of 2026-12-29 is the Team level
 * of this tree; without its Division the app could not tell that SKIN CARE and
 * MAKE UP belong to RNI. Additive: no existing column or row changes here.
 */
return new class extends Migration
{
    /** Whose work a unit does in this app; everything below inherits it. */
    private const WORK_TEAMS = [
        'RNI' => 'RNI',
        'MKT & BD/PRNI' => 'PRNI',
        'PRD/PIE' => 'PIE',
        'PRD/PROD' => 'PROD',
        'PRD/MIXING' => 'PROD',
        'PRD/PPIC' => 'PPIC',
        'QAC/QA' => 'QAC',
    ];

    /** Ids in VendorHub production (it_areas, it_departments), 2026-12-31. Parts have none there. */
    private const DIVISION_IDS = [
        'PRD' => 1, 'ADM' => 2, 'MKT & BD' => 3, 'RNI' => 4, 'KKI' => 5, 'QAC' => 10, 'SCM' => 11,
    ];

    private const TEAM_IDS = [
        'ADM/F&A' => 5, 'ADM/HR' => 18, 'ADM/GA&EHS' => 19, 'ADM/IT' => 7, 'ADM/MP' => 8,
        'MKT & BD/BM' => 20, 'MKT & BD/CIS' => 21, 'MKT & BD/MKT1' => 41, 'MKT & BD/MKT2' => 42,
        'MKT & BD/MKT3' => 43, 'MKT & BD/NEW BUSINESS' => 22, 'MKT & BD/SMKT' => 23, 'MKT & BD/PRNI' => 11,
        'KKI/KKI' => 13,
        'QAC/QA' => 28, 'QAC/QC' => 29,
        'RNI/SKIN CARE' => 30, 'RNI/MAKE UP' => 31, 'RNI/SENSORY' => 32,
        'RNI/REGULATORY & INNOVATION' => 33, 'RNI/MANAGEMENT & ANALYSIS' => 34,
        'PRD/PPIC' => 35, 'PRD/M&U' => 1, 'PRD/PROD' => 36, 'PRD/MIXING' => 37, 'PRD/PIE' => 38,
        'SCM/PUR' => 39, 'SCM/LOGISTIC' => 40,
    ];

    public function up(): void
    {
        if (! Schema::hasTable('org_units')) {
            Schema::create('org_units', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->string('level', 10); // division | team | part
                $table->string('name', 100);
                $table->string('work_team', 10)->nullable(); // NULL = the parent's, NONE = stop
                // The same unit in the company master (VendorHub), so names may differ.
                $table->string('source_system', 30)->nullable();
                $table->string('source_code', 100)->nullable();
                $table->index(['source_system', 'source_code']);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->timestamp('deleted_at')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }

        if (! Schema::hasColumn('users', 'org_unit_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('org_unit_id')->nullable()->index();
            });
        }

        if (DB::table('org_units')->exists()) {
            return;
        }

        $ids = [];
        /** @var list<array{0: string, 1: string, 2: string}> $units */
        $units = require database_path('data/org_structure_2026_10.php');

        foreach ($units as [$division, $team, $part]) {
            $path = '';
            $parentId = null;
            foreach (['division' => $division, 'team' => $team, 'part' => $part] as $level => $name) {
                if ($name === '') {
                    break;
                }
                $path = $path === '' ? $name : $path.'/'.$name;
                $sourceId = match ($level) {
                    'division' => self::DIVISION_IDS[strtoupper($path)] ?? null,
                    'team' => self::TEAM_IDS[strtoupper($path)] ?? null,
                    'part' => null,
                };
                $parentId = $ids[$path] ??= DB::table('org_units')->insertGetId([
                    'parent_id' => $parentId,
                    'level' => $level,
                    'name' => $name,
                    'work_team' => self::WORK_TEAMS[$path] ?? null,
                    'source_system' => $sourceId === null ? null : ($level === 'division' ? 'vendorhub.it_areas' : 'vendorhub.it_departments'),
                    'source_code' => $sourceId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'org_unit_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['org_unit_id']);
                $table->dropColumn('org_unit_id');
            });
        }
        Schema::dropIfExists('org_units');
    }
};
