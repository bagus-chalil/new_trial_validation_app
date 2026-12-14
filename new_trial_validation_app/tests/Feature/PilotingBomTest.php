<?php

use App\Models\MdBulk;
use App\Models\MdPackagingMaterial;
use App\Models\Trial;
use App\Models\User;
use App\Support\BomText;
use Illuminate\Support\Facades\DB;

/**
 * Piloting feedback #4: the BOM users paste from iERP (Bulk = 10 digits with
 * 3 as the 10th, PM = 10 digits with 7 as the 10th + 2 characters).
 */
const MOELL_BOM = "6729050033 MOL Moell Healthy Baby Care Sunscreen (HALAL) V2_261224\n"
    ."6729050087S0 MOL Moell Healthy Baby Care Sunscreen 30g (Alfa Series) #Master Box\n"
    ."6729050087T0 MOL Moell Healthy Baby Care Sunscreen 30g (Alfa Series) #Partisi\n"
    .'672905008710 MOL Moell Healthy Baby Care Sunscreen 30g (Alfa Series) #Tube+Cap';

test('a line-per-item BOM is read into one bulk and its PMs with components', function () {
    $items = BomText::parse(MOELL_BOM)['items'];

    expect($items)->toHaveCount(4)
        ->and($items[0])->toMatchArray(['code' => '6729050033', 'kind' => 'bulk', 'component' => null])
        ->and($items[0]['name'])->toBe('MOL Moell Healthy Baby Care Sunscreen (HALAL) V2_261224')
        ->and(collect($items)->where('kind', 'pm')->pluck('component')->all())->toBe(['Master Box', 'Partisi', 'Tube+Cap'])
        ->and(BomText::bulkCodes(MOELL_BOM))->toBe(['6729050033']);
});

test('a one-line quoted paste with codes glued to the names is read too, keeping UTF-8 intact', function () {
    $text = '"6582020013MLP Salm Skin Crème (HALAL) 658202001710MLP Salm Skin Crème™ 50ml #Tube+Cap+Foil Seal 6582020017R1MLP Salm Skin Crème 50ml #Inner Box V2"';
    $items = BomText::parse($text)['items'];

    expect(collect($items)->pluck('code')->all())->toBe(['6582020013', '658202001710', '6582020017R1'])
        ->and($items[0]['name'])->toBe('MLP Salm Skin Crème (HALAL)')
        ->and($items[1]['name'])->toBe('MLP Salm Skin Crème™ 50ml')
        ->and($items[2]['component'])->toBe('Inner Box V2');
});

test('free text, FG and WIP codes are not taken for Bulk or PM', function () {
    expect(BomText::parse('Same with existing'))->toBe(['items' => [], 'notes' => 'Same with existing'])
        ->and(BomText::parse('FG 631208004 / WIP 631208004101')['items'])->toBe([]);
});

test('pasting a BOM on the FG dialog links bulk and PMs and creates the missing master rows', function () {
    $pie = User::factory()->create(['role' => 'Staff', 'department' => 'QA']);
    // The pasted Bulk is on the official iERP list, so it may be created from the BOM.
    DB::table('md_ierp_items')->insert(['item_code' => '6729050033', 'supply_type' => '3', 'name' => 'MOL Moell', 'status' => 'N']);

    $this->actingAs($pie)->post(route('master-data.fg.store'), [
        'fg_code' => '672905008',
        'name' => 'Moell Sunscreen 30g',
        'bom_text' => MOELL_BOM,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(DB::table('md_fg_bulks')->where('fg_code', '672905008')->pluck('is_primary', 'bulk_code')->all())->toBe(['6729050033' => 1])
        ->and(DB::table('md_fg_packaging_materials')->where('fg_code', '672905008')->orderBy('pm_code')->pluck('pm_code')->all())
        ->toBe(['672905008710', '6729050087S0', '6729050087T0'])
        ->and(MdBulk::where('bulk_code', '6729050033')->value('name'))->toBe('MOL Moell Healthy Baby Care Sunscreen (HALAL) V2_261224')
        ->and(MdPackagingMaterial::where('pm_code', '6729050087S0')->value('name'))->toBe('MOL Moell Healthy Baby Care Sunscreen 30g (Alfa Series) #Master Box');
});

test('row input still requires PM codes that exist in the master', function () {
    $pie = User::factory()->create(['role' => 'Staff', 'department' => 'QA']);

    $this->actingAs($pie)->post(route('master-data.fg.store'), [
        'fg_code' => '672905009',
        'name' => 'Row input FG',
        'bulk_codes' => '6729050043',
        'pm_codes' => ['6729050097S0'],
    ])->assertSessionHasErrors('pm_codes.0');
});

test('the Report Summary gets the BOM as rows', function () {
    $owner = User::factory()->create(['role' => 'Staff', 'email' => 'owner@local.test']);
    $trial = Trial::create([
        'trial_code' => 'TRIAL-BOM-1', 'product_name' => 'Moell', 'finish_good_code' => '672905008',
        'product_type' => 'Tube', 'validation_scope' => ['Filling'], 'machine_used' => ['Machine A'],
        'progress_status' => 'Approved', 'current_step' => 'Closed', 'created_by' => 'owner@local.test',
        'batch_number' => 'N/A', 'bulk_code' => 'N/A', 'support_team' => 'QA', 'initiated_person_team' => 'PIE',
        'reason' => 'NPD', 'bom' => MOELL_BOM,
    ]);

    $this->actingAs($owner)->get(route('trials.report.show', $trial))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('bomItems', 4)
            ->where('bomItems.0.kind', 'bulk')
            ->where('bomItems.3.component', 'Tube+Cap'));
});
