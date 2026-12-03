<?php

use App\Actions\Validation\ImportInSheetAssessments;
use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\Product;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Services\Validation\InSheetAnalyzer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function inSheetFile(array $rows): string
{
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('IN');
    $ws->setCellValue([17, 9], 'Clients')->setCellValue([18, 9], 'Product Name')->setCellValue([22, 9], 'Risk');
    $n = 10;
    foreach ($rows as $r) {
        foreach ($r as $col => $value) {
            $ws->setCellValue([$col + 1, $n], $value);
        }
        $n++;
    }
    $path = tempnam(sys_get_temp_dir(), 'insheet').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

test('the IN sheet dry-run maps FG by name, suggests near names, and reports blockers without writing', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    MasterOption::query()->delete();
    MasterOption::create(['type' => 'product_type', 'name' => 'Tube', 'sort_order' => 0, 'is_active' => true]);
    MdFinishedGood::create(['fg_code' => '111', 'name' => 'ABC Serum 30ml', 'is_active' => true]);
    MdFinishedGood::create(['fg_code' => '222', 'name' => 'XYZ Cream Gold 50g V2_010126', 'is_active' => true]);

    $file = inSheetFile([
        [13 => 'DECEMBER', 15 => 'Tube', 16 => 'ABC', 17 => 'ABC Serum 30ml', 21 => 'LOW'],
        [13 => 'Drop', 15 => 'Tube', 16 => 'XYZ', 17 => 'XYZ Cream Gold 50g V2', 21 => 'MED'],
        [13 => 'DECEMBER', 15 => 'Tube', 16 => 'ABC', 17 => 'abc  serum 30ML', 21 => 'LOW'],
        [13 => 'DECEMBER', 15 => 'Jar', 16 => '', 17 => 'Unknown Thing', 21 => 'MED'],
    ]);

    $before = [DB::table('vd_assessments')->count(), DB::table('vd_cases')->count()];
    $result = app(InSheetAnalyzer::class)->analyze($file);
    unlink($file);

    [$a, $b, $c, $d] = $result['rows'];
    expect($a['fg_exact'])->toBe('111')->and($a['blocking'])->toContain('scope_missing')->not->toContain('fg_not_found');
    expect($b['fg_exact'])->toBeNull()->and($b['fg_suggested'])->toBe('222')->and($b['verdict'])->toBe('skip_drop')
        ->and($b['blocking'])->toContain('fg_needs_verification');
    expect($c['verdict'])->toBe('skip_duplicate_in_file');
    expect($d['blocking'])->toContain('client_missing', 'packaging_not_in_master', 'fg_not_found');
    expect($result['summary']['rows_read'])->toBe(4)->and($result['summary']['candidates_with_no_blocker'])->toBe(0);
    expect([DB::table('vd_assessments')->count(), DB::table('vd_cases')->count()])->toBe($before);
});

test('the IN sheet analyzer refuses a re-laid-out sheet', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('IN');
    $path = tempnam(sys_get_temp_dir(), 'insheet').'.xlsx';
    (new Xlsx($book))->save($path);

    expect(fn () => app(InSheetAnalyzer::class)->analyze($path))->toThrow(RuntimeException::class);
    unlink($path);
});

test('the IN sheet import creates marked Assessments once, skips no-trial rows, and rolls back cleanly', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    MasterOption::query()->delete();
    MdFinishedGood::create(['fg_code' => '111', 'name' => 'ABC Serum 30ml', 'is_active' => true]);
    MdFinishedGood::create(['fg_code' => '222', 'name' => 'XYZ Cream Gold 50g V2_010126', 'is_active' => true]);
    $user = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);

    $file = inSheetFile([
        [13 => 'DECEMBER', 14 => 'QCO', 15 => 'Tube', 16 => 'ABC', 17 => 'ABC Serum 30ml', 19 => 5000, 21 => 'LOW', 22 => '2026-10-26'],
        [13 => 'DECEMBER', 15 => 'Tube', 16 => 'XYZ', 17 => 'XYZ Cream Gold 50g V2', 21 => 'MED'],
        [13 => 'DECEMBER', 15 => 'Jar', 16 => 'NEW', 17 => 'Nothing Like Master', 21 => 'MED', 24 => 'TIDAK PERLU TRIAL'],
        [13 => 'Drop', 15 => 'Jar', 16 => 'DRP', 17 => 'Dropped Item', 21 => 'LOW'],
    ]);
    $analyzer = app(InSheetAnalyzer::class);
    $import = app(ImportInSheetAssessments::class);
    $rows = fn () => $analyzer->analyze($file)['rows'];

    // Dry run writes nothing.
    $stats = $import($rows(), $user, false, false);
    expect($stats['to_create'])->toBe(2)->and($stats['skipped_no_trial_needed'])->toBe(1)->and($stats['skipped_not_importable'])->toBe(1)->and($stats['created'])->toBe(0);
    expect(ValidationAssessment::count())->toBe(0);

    // Apply creates the two importable rows; the exact FG is set, the near match only noted.
    $stats = $import($rows(), $user, false, true);
    expect($stats['created'])->toBe(2)->and($stats['failed'])->toBe(0);
    $abc = ValidationAssessment::query()->where('product_name', 'ABC Serum 30ml')->firstOrFail();
    $xyz = ValidationAssessment::query()->where('product_name', 'XYZ Cream Gold 50g V2')->firstOrFail();
    expect($abc->notes)->toStartWith('[IN-sheet r10]')->and($abc->risk_level)->toBe('Low')->and($abc->qty_po)->toBe(5000)
        ->and($abc->case->case_type)->toBe('NPD')
        ->and(ValidationAssessmentExtra::where('assessment_id', $abc->id)->value('fg_code'))->toBe('111');
    expect($xyz->risk_level)->toBe('Medium')->and($xyz->notes)->toContain('Saran FG')->toContain('222')
        ->and(ValidationAssessmentExtra::where('assessment_id', $xyz->id)->value('fg_code'))->toBeNull();

    // Re-running does not duplicate.
    $import($rows(), $user, false, true);
    expect(ValidationAssessment::count())->toBe(2);

    // Rollback removes only what was imported and restores the counters.
    ValidationAssessment::create(['case_id' => 999999, 'product_name' => 'Manual', 'notes' => 'handmade']);
    expect($import->rollback())->toBe(['removed' => 2, 'kept' => 0]);
    expect(ValidationAssessment::pluck('product_name')->all())->toBe(['Manual']);
    expect(DB::table('vd_cases')->count())->toBe(0)->and((int) DB::table('vd_case_counters')->sum('last_seq'))->toBe(0);
    unlink($file);
});

test('the IN sheet import keeps a 300 character name (cut to 255, full name in the notes) and does not duplicate it on re-run', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    $user = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    $long = 'LONG '.str_repeat('x', 295);
    $file = inSheetFile([[13 => 'DECEMBER', 15 => 'Tube', 16 => 'LNG', 17 => $long, 21 => 'LOW']]);
    $import = app(ImportInSheetAssessments::class);
    $rows = fn () => app(InSheetAnalyzer::class)->analyze($file)['rows'];

    expect($import($rows(), $user, false, true)['created'])->toBe(1);
    $assessment = ValidationAssessment::firstOrFail();
    expect(mb_strlen($assessment->product_name))->toBe(255)->and($assessment->notes)->toContain($long);

    expect($import($rows(), $user, false, true)['created'])->toBe(0);
    expect(ValidationAssessment::count())->toBe(1);
    unlink($file);
});

test('the IN sheet import does not duplicate a row whose Assessment took the master product name', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    $user = User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
    MdFinishedGood::create(['fg_code' => '111', 'name' => 'ABC Serum 30ml', 'is_active' => true]);
    // Same FG code, different name: the Assessment will carry this product's name.
    Product::create(['product_name' => 'ABC Serum 30ml (Master Name)', 'finish_good_code' => '111', 'is_active' => true]);
    $file = inSheetFile([[13 => 'DECEMBER', 15 => 'Tube', 16 => 'ABC', 17 => 'ABC Serum 30ml', 21 => 'LOW']]);
    $import = app(ImportInSheetAssessments::class);
    $rows = fn () => app(InSheetAnalyzer::class)->analyze($file)['rows'];

    expect($import($rows(), $user, false, true)['created'])->toBe(1);
    expect(ValidationAssessment::firstOrFail()->product_name)->toBe('ABC Serum 30ml (Master Name)');

    expect($import($rows(), $user, false, true)['created'])->toBe(0);
    expect(ValidationAssessment::count())->toBe(1);
    unlink($file);
});
