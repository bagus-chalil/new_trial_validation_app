<?php

use App\Models\ImNumber;
use App\Models\MdBrand;
use App\Models\MdCustomer;
use App\Models\User;
use App\Services\MasterData\CustomerCatalog;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

test('customer import keeps customer and brand apart, splits brands on commas, and is idempotent', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Client');
    $sheet->fromArray([
        ['Company Name', 'Company Code', 'Customer Code', 'Client Category', 'Brand', ''],
        ['AIT (PT.Avo Innovation Technology)', 'AIT', 10106, 'Wait & See', 'Oasea, Avoskin, Grace & Glow', 'PT.Avo Innovation Technology'],
        ['MER (PT.Neohaus Indonesia)', 'MER', 10148, null, null, 'PT.Neohaus Indonesia'],
        ['MER (TM ONE)', 'MER', 10305, null, null, 'TM ONE GLOBAL RESOURCES'],
    ], null, 'A1');
    $path = sys_get_temp_dir().'/customers_'.uniqid().'.xlsx';
    (new Xlsx($book))->save($path);

    $this->artisan('master:import-customers', ['file' => $path])->assertSuccessful();
    $this->artisan('master:import-customers', ['file' => $path])->assertSuccessful();
    @unlink($path);

    $ait = MdCustomer::where('name', 'PT.Avo Innovation Technology')->firstOrFail();
    expect(MdCustomer::count())->toBe(3)
        ->and($ait->code)->toBe('AIT')->and($ait->customer_code)->toBe('10106')->and($ait->category)->toBe('Wait & See')
        ->and(MdBrand::where('customer_id', $ait->id)->orderBy('name')->pluck('name')->all())->toBe(['Avoskin', 'Grace & Glow', 'Oasea'])
        // two companies may share one code
        ->and(MdCustomer::where('code', 'MER')->count())->toBe(2);

    $options = collect(CustomerCatalog::options())->firstWhere('name', 'PT.Avo Innovation Technology');
    expect($options['brands'])->toContain('Avoskin');
});

test('an IM number stores the customer and a separate brand', function () {
    $customer = MdCustomer::create(['code' => 'AIT', 'name' => 'PT.Avo Innovation Technology', 'is_active' => true]);
    MdBrand::create(['customer_id' => $customer->id, 'name' => 'Avoskin']);
    $qa = User::factory()->create(['role' => 'Staff', 'department' => 'QAC']);

    $this->actingAs($qa)->post(route('validation.im.store'), [
        'brand_code' => 'AIT', 'product_part' => 'avoskin serum 30ml',
        'customer' => $customer->name, 'brand' => 'Avoskin',
    ])->assertRedirect();

    $im = ImNumber::where('number', 'IM-AIT-AVOSKIN SERUM 30ML')->firstOrFail();
    expect($im->customer)->toBe('PT.Avo Innovation Technology')->and($im->brand)->toBe('Avoskin');
});
