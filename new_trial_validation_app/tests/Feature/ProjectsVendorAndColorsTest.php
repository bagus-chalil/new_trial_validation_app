<?php

use App\Models\ActivityLog;
use App\Models\MasterOption;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorContact;
use App\Support\ProjectCategoryColors;
use Inertia\Testing\AssertableInertia as Assert;

function vendorFinanceUser(): User
{
    return User::factory()->create(['role' => 'Staff', 'department' => 'PIE']);
}

test('a finance user sees the vendor list with the number of POs per vendor', function () {
    $user = vendorFinanceUser();
    $project = Project::create(['name' => 'P']);
    VendorContact::create(['name' => 'PT Keosan', 'contact' => 'Mr. Ji']);
    VendorContact::create(['name' => 'PT Omega']);
    PurchaseOrder::create(['project_id' => $project->id, 'po_no' => '001', 'po_date' => '2026-12-01', 'vendor_name' => 'pt keosan']);

    $this->actingAs($user)->get(route('projects.vendors.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('projects/vendors')
            ->has('vendors', 2)
            ->where('vendors.0.name', 'PT Keosan')
            ->where('vendors.0.po_count', 1)
            ->where('vendors.1.po_count', 0));
});

test('users without finance access cannot open or change the vendor list', function () {
    $prod = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);
    $vendor = VendorContact::create(['name' => 'PT Keosan']);

    $this->actingAs($prod)->get(route('projects.vendors.index'))->assertForbidden();
    $this->actingAs($prod)->post(route('projects.vendors.store'), ['name' => 'X'])->assertForbidden();
    $this->actingAs($prod)->delete(route('projects.vendors.destroy', $vendor))->assertForbidden();
    expect(VendorContact::count())->toBe(1);
});

test('a vendor can be added, edited and removed, and each change is logged', function () {
    $user = vendorFinanceUser();

    $this->actingAs($user)->post(route('projects.vendors.store'), [
        'name' => ' PT Baru ', 'contact' => 'Budi', 'phone' => '021', 'email' => 'a@b.c', 'address' => 'Jakarta',
    ])->assertSessionHasNoErrors();
    $vendor = VendorContact::firstOrFail();
    expect($vendor->name)->toBe('PT Baru')->and($vendor->contact)->toBe('Budi');

    $this->actingAs($user)->put(route('projects.vendors.update', $vendor), ['name' => 'PT Baru Jaya', 'contact' => ''])
        ->assertSessionHasNoErrors();
    expect($vendor->refresh()->name)->toBe('PT Baru Jaya')->and($vendor->contact)->toBe('');

    $this->actingAs($user)->delete(route('projects.vendors.destroy', $vendor))->assertRedirect();
    expect(VendorContact::count())->toBe(0)
        ->and(ActivityLog::where('module', 'PROJECT_VENDOR')->pluck('action')->all())->toBe(['CREATE', 'UPDATE', 'DELETE']);
});

test('two vendors may not differ only in letter case, but a vendor keeps its own name on edit', function () {
    $user = vendorFinanceUser();
    $vendor = VendorContact::create(['name' => 'PT Keosan']);

    $this->actingAs($user)->post(route('projects.vendors.store'), ['name' => 'pt KEOSAN'])
        ->assertSessionHasErrors('name');
    $this->actingAs($user)->put(route('projects.vendors.update', $vendor), ['name' => 'PT KEOSAN'])
        ->assertSessionHasNoErrors();
    expect(VendorContact::count())->toBe(1)->and($vendor->refresh()->name)->toBe('PT KEOSAN');
});

test('a PO can be downloaded as a Word document', function () {
    $user = vendorFinanceUser();
    $project = Project::create(['name' => 'P']);
    $order = PurchaseOrder::create(['project_id' => $project->id, 'po_no' => '001/PO/PI/XII/2026', 'po_date' => '2026-12-01', 'vendor_name' => 'PT Keosan']);

    $response = $this->actingAs($user)->get(route('projects.purchase-orders.word', $order))->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/msword')
        ->and($response->headers->get('Content-Disposition'))->toContain('PO-001-PO-PI-XII-2026.doc')
        ->and($response->getContent())->toContain('PT Keosan');

    $prod = User::factory()->create(['role' => 'Staff', 'department' => 'PROD']);
    $this->actingAs($prod)->get(route('projects.purchase-orders.word', $order))->assertForbidden();
});

test('every category gets a stable default colour and the portfolio sends them', function () {
    MasterOption::create(['type' => 'project_category', 'name' => 'Machine', 'is_active' => 1]);
    MasterOption::create(['type' => 'project_category', 'name' => 'Improvement', 'is_active' => 1]);
    Project::create(['name' => 'P', 'category' => 'Quality']);
    $admin = User::factory()->create(['role' => 'Admin']);

    expect(ProjectCategoryColors::all())->toBe([
        'Improvement' => ProjectCategoryColors::PALETTE[0],
        'Machine' => ProjectCategoryColors::PALETTE[1],
        'Quality' => ProjectCategoryColors::PALETTE[2],
    ]);

    $this->actingAs($admin)->get(route('projects.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('categoryColors.Machine', ProjectCategoryColors::PALETTE[1])
            ->where('can.manageCategoryColors', true));
});

test('an admin can pick category colours; invalid values and non-admins are rejected', function () {
    MasterOption::create(['type' => 'project_category', 'name' => 'Machine', 'is_active' => 1]);
    $admin = User::factory()->create(['role' => 'Admin']);
    $staff = vendorFinanceUser();

    $this->actingAs($admin)->put(route('projects.category-colors.save'), ['colors' => ['Machine' => '#FF0000']])
        ->assertSessionHasNoErrors();
    expect(ProjectCategoryColors::all()['Machine'])->toBe('#ff0000');

    $this->actingAs($admin)->put(route('projects.category-colors.save'), ['colors' => ['Machine' => 'red']])
        ->assertSessionHasErrors('colors.Machine');
    $this->actingAs($staff)->put(route('projects.category-colors.save'), ['colors' => ['Machine' => '#00ff00']])
        ->assertForbidden();
    expect(ProjectCategoryColors::all()['Machine'])->toBe('#ff0000');
});
