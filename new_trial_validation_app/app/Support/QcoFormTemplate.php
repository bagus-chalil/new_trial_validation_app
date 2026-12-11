<?php

namespace App\Support;

/**
 * The fixed skeleton of the QCO form FR.MKT.003 (NPD): which rows each block
 * has and which team owns it. Mirrors the paper / workbook so the form reads
 * the same; stored answers are merged over these defaults.
 */
class QcoFormTemplate
{
    public const ORDER_TYPES = ['BSTS', 'FT', 'DI'];

    public const BUSINESS_TYPES = ['ODM - Full Buy', 'ODM - Full Service', 'OEM - Full Buy', 'OEM - Full Service'];

    public const SOURCES = ['local', 'import', 'customer'];

    public const RISKS = ['H', 'M', 'L'];

    public const APPROVAL_STATUSES = ['Approve', 'Reject', 'Postpone'];

    /** @var array<string, list<string>> */
    public const PM_SECTIONS = [
        'primary' => ['Bottle / Tube / Case / Sachet', 'Insert / Mika / Sponge / Puff', 'Cap / Applicator / Spray'],
        'secondary' => ['Label', 'Puff', 'Applicator', 'Safety seal', 'Unit Box'],
        'tertiary' => ['Inner Box / Shrink', 'Shipper Label', 'Master Box'],
    ];

    /** @var list<array{key: string, label: string, team: string}> */
    public const CERTIFICATIONS = [
        ['key' => 'bpom', 'label' => 'BPOM Number', 'team' => 'RNI - RA'],
        ['key' => 'halal', 'label' => 'Halal - LPPOM MUI', 'team' => 'RNI - RA'],
        ['key' => 'cfs', 'label' => 'CFS - Certificate of Sales', 'team' => 'RNI - RA'],
        ['key' => 'vegan', 'label' => 'VEGAN', 'team' => 'RNI - RA'],
        ['key' => 'cosmos', 'label' => 'COSMOS', 'team' => 'RNI - RA'],
        ['key' => 'other', 'label' => 'Others', 'team' => 'RNI - RA'],
    ];

    /** @var list<array{key: string, label: string, team: string}> */
    public const VALIDATION_STAGE = [
        ['key' => 'stability', 'label' => 'Stability Test', 'team' => 'RNI - Formulation'],
        ['key' => 'bulk_expiry', 'label' => 'Bulk Expiry date', 'team' => 'RNI - Formulation'],
        ['key' => 'volume', 'label' => 'Volume Test', 'team' => 'RNI - Formulation'],
        ['key' => 'weight_loss', 'label' => 'Weight Loss', 'team' => 'RNI - Formulation'],
        ['key' => 'dtc', 'label' => 'DTC Level', 'team' => 'RNI - Formulation'],
        ['key' => 'compatibility', 'label' => 'Compatibility Test', 'team' => 'RNI - Support'],
        ['key' => 'risk_level', 'label' => 'Risk Level for Validation', 'team' => 'QA Validation'],
        ['key' => 'tooling_trial', 'label' => 'Tooling Trial', 'team' => "P'RNI"],
        ['key' => 'sun_test', 'label' => 'Sun Test', 'team' => "P'RNI"],
        ['key' => 'other_test', 'label' => 'Other Test', 'team' => ''],
    ];

    /** @var list<array{key: string, label: string, team: string}> */
    public const MANUFACTURING_STAGE = [
        ['key' => 'weighing', 'label' => 'Weighing', 'team' => 'RNI - Formulation'],
        ['key' => 'mixing', 'label' => 'Mixing', 'team' => 'RNI - Formulation'],
        ['key' => 'filling', 'label' => 'Filling', 'team' => 'QA Validation'],
        ['key' => 'packing', 'label' => 'Packing', 'team' => 'QA Validation'],
        ['key' => 'qc_test', 'label' => 'QC Test', 'team' => 'QC'],
        ['key' => 'palletization', 'label' => 'Palletization', 'team' => "P'RNI"],
    ];

    /** @var list<array{key: string, label: string}> */
    public const CATEGORY_FIELDS = [
        ['key' => 'code', 'label' => 'Product Category'],
        ['key' => 'business_type', 'label' => 'Business Type'],
        ['key' => 'primary_sourcing', 'label' => 'Primary Sourcing'],
        ['key' => 'formula', 'label' => 'Formula'],
        ['key' => 'mixer', 'label' => 'Mixer'],
        ['key' => 'packing', 'label' => 'Packing'],
        ['key' => 'product_type_1', 'label' => 'Product Type I'],
        ['key' => 'product_type_2', 'label' => 'Product Type II'],
    ];

    /** @var list<array{key: string, label: string}> */
    public const APPROVAL_TEAMS = [
        ['key' => 'prni', 'label' => "P'RNI - Packaging"],
        ['key' => 'rni_formulation', 'label' => 'RNI - Formulation'],
        ['key' => 'purchasing_pm', 'label' => 'Purchasing PM'],
        ['key' => 'purchasing_rm', 'label' => 'Purchasing RM'],
        ['key' => 'qa', 'label' => 'Quality Assurance'],
        ['key' => 'prod_mixing', 'label' => 'Production - Mixing'],
        ['key' => 'prod_fillpack', 'label' => 'Production - FillPack'],
        ['key' => 'ppic', 'label' => 'PPIC'],
        ['key' => 'qc', 'label' => 'Quality Control'],
        ['key' => 'logistic', 'label' => 'Logistic'],
    ];

    /** @var list<array{key: string, label: string}> */
    public const FINAL_STATUSES = [
        ['key' => 'erp_quality', 'label' => 'ERP code creation - Quality Review'],
        ['key' => 'erp_bm', 'label' => 'ERP code creation - BM Review'],
        ['key' => 'batch_quality', 'label' => 'Commercial batch - Quality Review'],
    ];

    /**
     * Stored answers merged over the template rows, so a form saved before a
     * row existed still renders every row.
     *
     * @param  array<string, mixed>|null  $stored
     * @return array<string, mixed>
     */
    public static function blocks(?array $stored = null): array
    {
        $stored ??= [];

        $pm = [];
        foreach (self::PM_SECTIONS as $section => $names) {
            $rows = $stored['pm_items'][$section] ?? null;
            $pm[$section] = is_array($rows) ? array_values($rows) : array_map(fn (string $n) => self::pmRow($n), $names);
        }

        return [
            'pm_items' => $pm,
            'certifications' => self::merge(self::CERTIFICATIONS, $stored['certifications'] ?? [], ['checked' => false, 'due_date' => '', 'note' => '']),
            'validation_stage' => self::merge(self::VALIDATION_STAGE, $stored['validation_stage'] ?? [], ['checked' => false, 'done' => false, 'note' => '', 'link' => '']),
            'manufacturing_stage' => self::merge(self::MANUFACTURING_STAGE, $stored['manufacturing_stage'] ?? [], ['checked' => false, 'need_risk' => '', 'note' => '']),
            'category' => array_merge(array_fill_keys(array_column(self::CATEGORY_FIELDS, 'key'), ''), is_array($stored['category'] ?? null) ? $stored['category'] : []),
            'approvals' => self::merge(self::APPROVAL_TEAMS, $stored['approvals'] ?? [], self::approvalDefaults()),
            'final_status' => self::merge(self::FINAL_STATUSES, $stored['final_status'] ?? [], self::approvalDefaults()),
        ];
    }

    /** @return array{name: string, source: string, risk: string, note: string} */
    public static function pmRow(string $name = ''): array
    {
        return ['name' => $name, 'source' => '', 'risk' => '', 'note' => ''];
    }

    /** @return array{status: string, postpone_until: string, comment: string, signed_by: string, signed_at: string} */
    public static function approvalDefaults(): array
    {
        return ['status' => '', 'postpone_until' => '', 'comment' => '', 'signed_by' => '', 'signed_at' => ''];
    }

    /**
     * @param  list<array<string, string>>  $template
     * @param  array<string, mixed>  $stored  rows keyed by `key`
     * @param  array<string, mixed>  $defaults
     * @return list<array<string, mixed>>
     */
    private static function merge(array $template, array $stored, array $defaults): array
    {
        $byKey = [];
        foreach ($stored as $row) {
            if (is_array($row) && isset($row['key'])) {
                $byKey[$row['key']] = $row;
            }
        }

        return array_map(function (array $t) use ($byKey, $defaults) {
            $row = is_array($byKey[$t['key']] ?? null) ? $byKey[$t['key']] : [];

            // A cleared date / text arrives as null; the form wants the default back.
            $values = array_filter(array_intersect_key($row, $defaults), fn ($v) => $v !== null);

            return array_merge($defaults, $t, $values);
        }, $template);
    }
}
