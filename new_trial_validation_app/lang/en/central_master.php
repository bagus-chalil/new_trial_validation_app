<?php

// Central FG / Bulk / Packaging Material master data (Trial Validation v2.0 Tahap M).
return [
    'head_title' => 'FG, Bulk, PM Master',
    'title' => 'FG, Bulk, and Packaging Material Master',
    'description' => 'One source of truth for FG, Bulk and PM codes. IPC uses the same data and writes here through its own Product Master page.',
    'readonly_note' => 'You can view this data. Only PIE and Admin can change it.',

    'tabs' => ['fg' => 'Finished Good', 'bulk' => 'Bulk', 'pm' => 'Packaging Material'],

    'filters' => [
        'search' => 'Search code or name',
        'status' => 'Status',
        'all' => 'All',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'unverified' => 'Not verified',
        'apply' => 'Apply',
    ],

    'columns' => [
        'fg_code' => 'FG Code',
        'name' => 'Name',
        'brand_customer' => 'Brand',
        'product_type' => 'Product Type',
        'bulks' => 'Bulk',
        'pms' => 'PM',
        'bom' => 'BOM',
        'status' => 'Status',
        'source' => 'Source',
        'action' => 'Action',
        'bulk_code' => 'Bulk Code',
        'fg_count' => 'Used in FG',
        'pm_code' => 'PM Code',
        'pm_type' => 'Type',
        'supplier' => 'Supplier',
        'uom' => 'UoM',
        'description' => 'Description / specification',
    ],

    'status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
        'verified' => 'iERP verified',
        'unverified' => 'Not verified',
    ],

    'source' => ['manual' => 'Manual entry', 'ipc_seed' => 'Initial from IPC', 'ierp' => 'iERP', 'ipc_app' => 'IPC app'],
    'pm_types' => ['primary' => 'Primary', 'secondary' => 'Secondary', 'tertiary' => 'Tertiary'],

    'actions' => [
        'add_fg' => 'Add FG',
        'add_bulk' => 'Add Bulk',
        'add_pm' => 'Add PM',
        'edit' => 'Edit',
        'save' => 'Save',
        'activate' => 'Activate',
        'deactivate' => 'Deactivate',
    ],

    'form' => [
        'fg_title_create' => 'Add Finished Good',
        'fg_title_edit' => 'Edit Finished Good',
        'bulk_title_create' => 'Add Bulk',
        'bulk_title_edit' => 'Edit Bulk',
        'pm_title_create' => 'Add Packaging Material',
        'pm_title_edit' => 'Edit Packaging Material',
        'bulk_codes' => 'Bulk codes',
        'bulk_codes_hint' => 'Separate with commas, spaces or new lines. Unknown codes are created automatically. The first code becomes the main bulk.',
        'pm_codes' => 'Packaging Material',
        'pm_placeholder' => 'Select PM',
        'pm_search' => 'Search PM',
        'pm_empty' => 'No PM found. Add it first in the Packaging Material tab.',
        'bom' => 'Summarize BOM',
        'bom_hint' => 'The first bulk is the primary one. Bulk/PM codes not in the master yet are created automatically when the BOM is pasted from iERP; in row input, PM codes are picked from the Packaging Material tab.',
        'bom_mode_paste' => 'Paste from iERP',
        'bom_mode_rows' => 'Row input',
        'bom_paste_placeholder' => "Paste the BOM from iERP here, e.g.:\n6729050033 MOL Moell ... Sunscreen\n6729050087S0 MOL Moell ... 30g #Master Box",
        'bom_paste_hint' => 'Bulk (10 digits) and PM (12 characters) codes are read automatically; text after # becomes the PM component.',
        'bom_paste_replace_hint' => 'If filled, this FG\'s BOM is replaced by the pasted one. Leave it empty to keep the current BOM.',
        'bom_kind' => 'Type',
        'bom_bulk' => 'Bulk',
        'bom_pm' => 'PM',
        'bom_code' => 'Code',
        'bom_bulk_placeholder' => 'Bulk code',
        'bom_add_bulk' => 'Add Bulk',
        'bom_add_pm' => 'Add PM',
        'bom_remove' => 'Remove line',
        'bom_empty' => 'No Bulk / PM yet.',
        'bom_more' => '+:count more PM',
        'code_locked' => 'The code cannot be changed.',
        'unverified_hint' => 'A new FG stays unverified until its code matches the official iERP list.',
        'none' => 'Not set',
    ],

    'toast' => [
        'created' => ':code added.',
        'saved' => ':code saved.',
    ],

    'validation' => [
        'dummy_fg' => 'Dummy FG codes cannot enter the master.',
        'fg_exists' => 'This FG code already exists.',
        'bulk_exists' => 'This Bulk code already exists.',
        'pm_exists' => 'This PM code already exists.',
        'code_locked' => 'The code cannot be changed while editing.',
    ],

    'empty' => 'No data yet.',
    'item_label' => 'items',
    'add_from_assessment' => 'FG not there yet? Add it in FG Master',
    'add_from_assessment_ask' => 'FG not there yet? Ask PIE / Admin to add it in FG Master.',
];
