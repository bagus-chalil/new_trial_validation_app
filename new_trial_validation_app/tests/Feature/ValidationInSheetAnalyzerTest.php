<?php

use App\Models\MasterOption;
use App\Models\MdFinishedGood;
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
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('IN');
    $path = tempnam(sys_get_temp_dir(), 'insheet').'.xlsx';
    (new Xlsx($book))->save($path);

    expect(fn () => app(InSheetAnalyzer::class)->analyze($path))->toThrow(RuntimeException::class);
    unlink($path);
});
