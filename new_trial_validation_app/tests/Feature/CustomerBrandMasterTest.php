<?php

use App\Models\ImNumber;
use App\Models\MasterOption;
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

test('the Customer & Brand admin page lists, saves with brands, and switches a customer off', function () {
    $admin = User::factory()->create(['role' => 'Admin']);
    $viewer = User::factory()->create(['role' => 'Viewer']);

    $this->actingAs($viewer)->get(route('master-data.customers.index'))->assertOk();
    $this->actingAs($viewer)->post(route('master-data.customers.store'), ['code' => 'ZZZ', 'name' => 'No'])->assertForbidden();

    $this->actingAs($admin)->post(route('master-data.customers.store'), [
        'code' => 'goo', 'name' => 'Google', 'customer_code' => '10999', 'brands' => "YouTube\nGemini, Pixel",
    ])->assertRedirect();

    $google = MdCustomer::where('name', 'Google')->firstOrFail();
    expect($google->code)->toBe('GOO')
        ->and(MdBrand::where('customer_id', $google->id)->where('is_active', true)->orderBy('name')->pluck('name')->all())->toBe(['Gemini', 'Pixel', 'YouTube']);

    // dropping a brand from the list switches it off but keeps the row
    $this->actingAs($admin)->post(route('master-data.customers.store'), ['id' => $google->id, 'code' => 'GOO', 'name' => 'Google', 'brands' => 'YouTube'])->assertRedirect();
    expect(MdBrand::where('customer_id', $google->id)->where('is_active', true)->pluck('name')->all())->toBe(['YouTube'])
        ->and(MdBrand::where('customer_id', $google->id)->count())->toBe(3);

    // a name already used by another customer is refused
    MdCustomer::create(['code' => 'AAA', 'name' => 'Other', 'is_active' => true]);
    $this->actingAs($admin)->post(route('master-data.customers.store'), ['id' => $google->id, 'code' => 'GOO', 'name' => 'Other'])->assertSessionHasErrors('name');

    $this->actingAs($admin)->post(route('master-data.customers.toggle-active', $google->id))->assertRedirect();
    expect($google->fresh()->is_active)->toBeFalse()
        ->and(collect(CustomerCatalog::options())->pluck('name')->all())->not->toContain('Google');

    $this->actingAs($admin)->get(route('master-data.customers.index', ['q' => 'youtube']))->assertOk()
        ->assertInertia(fn ($page) => $page->component('master-data/customers')->where('customers.total', 1));
});

test('PRNI can add a customer and a brand but cannot edit or switch anything on or off', function () {
    $prni = User::factory()->create(['role' => 'Staff', 'department' => 'PRNI']);
    $existing = MdCustomer::create(['code' => 'AAA', 'name' => 'Existing', 'is_active' => true]);

    $this->actingAs($prni)->get(route('projects.toolings.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('canAddCustomers', true)->where('canManageMasterData', false));
    $this->actingAs($prni)->get(route('master-data.customers.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.add', true)->where('can.manage', false));

    $this->actingAs($prni)->post(route('master-data.customers.store'), ['code' => 'new', 'name' => 'New Client', 'brands' => 'Glow, Shine'])->assertRedirect();
    $option = collect(CustomerCatalog::options())->firstWhere('name', 'New Client');
    expect($option['code'])->toBe('NEW')->and($option['brands'])->toBe(['Glow', 'Shine']);

    $this->actingAs($prni)->post(route('master-data.customers.store'), ['code' => 'AAA', 'name' => 'Existing'])->assertSessionHasErrors('name');
    $this->actingAs($prni)->post(route('master-data.customers.store'), ['id' => $existing->id, 'code' => 'BBB', 'name' => 'Renamed'])->assertForbidden();
    $this->actingAs($prni)->post(route('master-data.customers.brands.store', $existing->id), ['name' => 'Cessa'])->assertSessionHasNoErrors();
    expect(MdBrand::where('customer_id', $existing->id)->where('is_active', true)->pluck('name')->all())->toBe(['Cessa']);
    // A brand QA switched off stays off.
    MdBrand::where('customer_id', $existing->id)->update(['is_active' => false]);
    $this->actingAs($prni)->post(route('master-data.customers.brands.store', $existing->id), ['name' => 'Cessa'])->assertSessionHasErrors('name');
    expect(MdBrand::where('customer_id', $existing->id)->sole()->is_active)->toBeFalse();
    $this->actingAs($prni)->post(route('master-data.customers.toggle-active', $existing->id))->assertForbidden();
    expect($existing->fresh()->only(['code', 'name', 'is_active']))->toBe(['code' => 'AAA', 'name' => 'Existing', 'is_active' => true]);
});

test('a PRNI Viewer and other departments cannot add a customer', function (string $role, string $department) {
    $user = User::factory()->create(['role' => $role, 'department' => $department]);

    $this->actingAs($user)->post(route('master-data.customers.store'), ['code' => 'NEW', 'name' => 'New Client'])->assertForbidden();
    expect(MdCustomer::count())->toBe(0);

    $existing = MdCustomer::create(['code' => 'AAA', 'name' => 'Existing', 'is_active' => true]);
    $this->actingAs($user)->post(route('master-data.customers.brands.store', $existing->id), ['name' => 'X'])->assertForbidden();
})->with([['Viewer', 'PRNI'], ['Staff', 'RNI']]);

test('product category import reads the Product sheet and is idempotent', function () {
    if (! class_exists(ZipArchive::class)) {
        $this->markTestSkipped('ZipArchive extension not enabled.');
    }

    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet()->setTitle('Product');
    $sheet->fromArray([
        ['Product Name', 'Category', 'Category Code'],
        ['Blusher (Liquid)', 'Make up', null],
        ['Serum', 'Skin Care', null],
        ['Bronzer', 'Make up', null],
    ], null, 'A1');
    $path = sys_get_temp_dir().'/product_categories_'.uniqid().'.xlsx';
    (new Xlsx($book))->save($path);

    $this->artisan('master:import-product-categories', ['file' => $path])->assertSuccessful();
    $this->artisan('master:import-product-categories', ['file' => $path])->assertSuccessful();
    @unlink($path);

    expect(MasterOption::where('type', 'product_category')->orderBy('sort_order')->pluck('name')->all())
        ->toBe(['Make up', 'Skin Care']);
});

test('a code typed with spaces is tidied, and a registered name is explained instead of just refused', function () {
    $admin = User::factory()->create(['role' => 'Admin']);
    $store = fn (array $data) => $this->actingAs($admin)->post(route('master-data.customers.store'), $data);

    $store(['code' => ' kki  ces', 'name' => 'PT Contoh Satu'])->assertSessionHasNoErrors();
    expect(MdCustomer::sole()->code)->toBe('KKI-CES');

    $store(['code' => 'ABC', 'name' => 'PT Contoh Satu'])
        ->assertSessionHasErrors(['name' => __('customer_brand.guide.name_taken', ['name' => 'PT Contoh Satu', 'code' => 'KKI-CES'])]);
    $store(['code' => 'A/B', 'name' => 'PT Contoh Dua'])->assertSessionHasErrors(['code' => __('customer_brand.guide.code_format')]);

    MdCustomer::query()->update(['is_active' => false]);
    $store(['code' => 'ABC', 'name' => 'PT Contoh Satu'])
        ->assertSessionHasErrors(['name' => __('customer_brand.guide.name_taken_inactive', ['name' => 'PT Contoh Satu', 'code' => 'KKI-CES'])]);
});
