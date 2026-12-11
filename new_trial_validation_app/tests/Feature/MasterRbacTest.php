<?php

use App\Models\User;

function rbacUser(string $department, string $role = 'Staff'): User
{
    return User::factory()->create(['role' => $role, 'department' => $department]);
}

// Setup masters (Masters, Parameters, Production Line): PIE and PROD editors + Admin only.
test('setup masters are limited to PIE and PROD editors and Admin', function (string $routeName) {
    foreach ([rbacUser('PIE'), rbacUser('PROD'), rbacUser('PRD'), rbacUser('Production', 'Admin')] as $allowed) {
        $this->actingAs($allowed)->get(route($routeName))->assertOk();
    }

    foreach ([rbacUser('QA'), rbacUser('RNI'), rbacUser('PRNI'), rbacUser('PPIC'), rbacUser('PIE', 'Viewer'), rbacUser('PROD', 'Viewer')] as $denied) {
        $this->actingAs($denied)->get(route($routeName))->assertForbidden();
    }
})->with(['admin.masters.index', 'admin.parameters.index', 'admin.machines.index']);

test('a generic Staff role outside PIE and PROD can no longer write a setup master', function () {
    $qa = rbacUser('QA');

    $this->actingAs($qa)->post(route('admin.masters.store'), ['type' => 'product_type', 'name' => 'Nope', 'sort_order' => 1, 'is_active' => 1])->assertForbidden();
    $this->actingAs($qa)->post(route('admin.parameters.store'), ['product_type' => 'Tube', 'parameter_name' => 'Nope'])->assertForbidden();
    $this->actingAs($qa)->post(route('admin.machines.store'), ['name' => 'Nope'])->assertForbidden();
});

// Customer & Brand and the central FG / Bulk / PM master: QA editors and Admin.
test('customer and brand master is editable by QA and Admin only, readable by everybody', function () {
    foreach ([rbacUser('PIE'), rbacUser('PROD'), rbacUser('QA', 'Viewer'), rbacUser('RNI')] as $reader) {
        $this->actingAs($reader)->get(route('master-data.customers.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('can.manage', false));
        $this->actingAs($reader)->post(route('master-data.customers.store'), ['company_name' => 'Acme', 'company_code' => 'ACM'])->assertForbidden();
    }

    foreach ([rbacUser('QA'), rbacUser('QAC'), rbacUser('Production', 'Admin')] as $editor) {
        $this->actingAs($editor)->get(route('master-data.customers.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('can.manage', true));
    }
});
