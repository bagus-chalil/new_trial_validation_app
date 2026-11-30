<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StartupCheck extends Model
{
    public const STATUS_AVAILABLE = 'Available';

    public const STATUS_NOT_AVAILABLE = 'Not Available';

    public const STATUS_CONFORM = 'Conform';

    public const STATUS_NOT_CONFORM = 'Not Conform';

    public const STATUS_MATCH_WITH_BOM = 'Match With BOM';

    public const STATUS_NOT_MATCH_WITH_BOM = 'Not Match With BOM';

    public const STATUS_BULK_RELEASE = 'Bulk Release';

    public const STATUS_BULK_NOT_YET_RELEASE = 'Bulk Not Yet Release';

    public const STATUS_COMPLETE = 'Complete';

    public const STATUS_NOT_YET_COMPLETE = 'Not Yet Complete';

    public const STATUS_NA = 'N/A';

    /**
     * Real Choice values, confirmed 2026-09-03 against a live legacy Power Apps screenshot
     * (previously unknown — the SharePoint export alone didn't expose them, see the comment on
     * checklistGroups() below).
     */
    public const VALIDATION_REPORT_READY = 'Ready';

    public const VALIDATION_REPORT_NO_REPORT_VALIDATION = 'No Report Validation';

    public const VALIDATION_REPORT_EXISTING_PRODUCT = 'Existing Product';

    /** @var array<int, string> */
    public const VALIDATION_REPORT_OPTIONS = [
        self::VALIDATION_REPORT_READY,
        self::VALIDATION_REPORT_NO_REPORT_VALIDATION,
        self::VALIDATION_REPORT_EXISTING_PRODUCT,
    ];

    /**
     * Available / Not Available checklist items — confirmed against the real Power Apps
     * export 2026-09-02 (ipc_app/app_legacy/, Controls/4.json): the 3 header items plus all
     * 5 machine checks (machine checks were previously mis-grouped as Conform/Not Conform).
     *
     * @var array<string, string>
     */
    public const AVAILABILITY_FIELDS = [
        'product_standard_status' => 'Product Standard',
        'sample_challenge_test_status' => 'Sample Challenge Test',
        'wi_im_match_status' => 'WI / IM Already Match',
        'machine_vision_status' => 'Machine Vision System',
        'machine_weigher_status' => 'Machine Weigher Check',
        'machine_roller_status' => 'Machine Roller / Sheetmask',
        'machine_load_cell_status' => 'Machine Load Cell',
        'machine_balance_status' => 'Machine Balance',
    ];

    /**
     * Conform / Not Conform checklist items — includes 5 items that were entirely missing
     * from the original guessed schema (found in the real export).
     *
     * @var array<string, string>
     */
    public const CONFORM_FIELDS = [
        'standard_weight_masterbox_status' => 'Standard Weight Masterbox',
    ];

    /**
     * Conform / Not Conform / N/A fields — Scan BPOM, Vacuum Test, 30 PCS appearance and
     * Functional Test can be N/A (e.g. when not applicable for the product type).
     * Scan BPOM + Vacuum Test moved here from CONFORM_FIELDS on user request (2026-11-30).
     *
     * @var array<string, string>
     */
    public const CONFORM_NA_FIELDS = [
        'scan_bpom_status' => 'Scan Number NA with BPOM Mobile',
        'sample_30pcs_vacuum_status' => 'Vacuum Test',
        'sample_30pcs_appearance_status' => 'Appearance, Coding, Attribute',
        'functional_test_status' => 'Functional Test (5 PCS Sample)',
    ];

    /**
     * "Pemeriksaan Berat Produk" block of the paper forms — asked once on the Startup Check form
     * as their own card, not part of the numbered checklist above (which has its own, different
     * Vacuum Test / Appearance, Coding, Attribute items). Conform / Not Conform / N/A.
     *
     * @var array<string, string>
     */
    public const PRODUCT_CHECK_FIELDS = [
        'product_appearance_status' => 'Appearance',
        'product_leakage_test_status' => 'Uji Kebocoran',
    ];

    /** @var array<int, string> */
    public const PRODUCT_CHECK_OPTIONS = [self::STATUS_CONFORM, self::STATUS_NOT_CONFORM, self::STATUS_NA];

    /** @var array<string, string> */
    public const PM_BOM_MATCH_FIELDS = [
        'pm_bom_match_status' => 'All PM Already Match With BOM',
    ];

    /** @var array<string, string> */
    public const BULK_STATUS_FIELDS = [
        'bulk_status_status' => 'Bulk Status',
    ];

    /** @var array<string, string> */
    public const IDENTITY_LINE_BOARD_FIELDS = [
        'identity_line_board_status' => 'Identity Line Board',
    ];

    /**
     * `validation_report_status` is deliberately excluded from every group above: it's a
     * standalone 3-option Choice field (see VALIDATION_REPORT_OPTIONS), not a two-value
     * button group, and is rendered separately in the Parameter Filling section.
     *
     * @return list<array{key: string, fields: array<string, string>, options: array<int, string>}>
     */
    public static function checklistGroups(): array
    {
        return [
            ['key' => 'availability', 'fields' => self::AVAILABILITY_FIELDS, 'options' => [self::STATUS_AVAILABLE, self::STATUS_NOT_AVAILABLE]],
            ['key' => 'conform', 'fields' => self::CONFORM_FIELDS, 'options' => [self::STATUS_CONFORM, self::STATUS_NOT_CONFORM]],
            ['key' => 'conform_na', 'fields' => self::CONFORM_NA_FIELDS, 'options' => [self::STATUS_CONFORM, self::STATUS_NOT_CONFORM, self::STATUS_NA]],
            ['key' => 'pm_bom_match', 'fields' => self::PM_BOM_MATCH_FIELDS, 'options' => [self::STATUS_MATCH_WITH_BOM, self::STATUS_NOT_MATCH_WITH_BOM]],
            ['key' => 'bulk_status', 'fields' => self::BULK_STATUS_FIELDS, 'options' => [self::STATUS_BULK_RELEASE, self::STATUS_BULK_NOT_YET_RELEASE]],
            ['key' => 'identity_line_board', 'fields' => self::IDENTITY_LINE_BOARD_FIELDS, 'options' => [self::STATUS_COMPLETE, self::STATUS_NOT_YET_COMPLETE]],
        ];
    }

    /**
     * Same as checklistGroups(), minus Standard Weight Masterbox for the Filling-only flow —
     * it has no master box, so the item isn't asked there (user, 2026-10-27).
     *
     * @return list<array{key: string, fields: array<string, string>, options: array<int, string>}>
     */
    public static function checklistGroupsFor(IpcBatch $batch): array
    {
        $groups = self::checklistGroups();

        if ($batch->flow_type !== IpcBatch::FLOW_FILLING) {
            return $groups;
        }

        return array_values(array_filter(array_map(function (array $group) {
            unset($group['fields']['standard_weight_masterbox_status']);

            return $group;
        }, $groups), fn (array $group) => $group['fields'] !== []));
    }

    protected $fillable = [
        'ipc_batch_id',
        'user_id',
        'product_standard_status',
        'sample_challenge_test_status',
        'wi_im_match_status',
        'im_document_number',
        'pm_bom_match_status',
        'bulk_status_status',
        'machine_vision_status',
        'machine_weigher_status',
        'machine_roller_status',
        'machine_load_cell_status',
        'machine_balance_status',
        'validation_report_status',
        'identity_line_board_status',
        'scan_bpom_status',
        'sample_30pcs_appearance_status',
        'sample_30pcs_vacuum_status',
        'functional_test_status',
        'standard_weight_masterbox_status',
        'filling_range_min',
        'filling_range_max',
        'density',
        'density_not_applicable',
        'average_of_empty_bottle_weight',
        'heating',
        'coding_format_primary',
        'coding_format_secondary',
        'coding_format_tersier',
        'coding_operator_na_primary',
        'coding_operator_na_secondary',
        'coding_operator_na_tersier',
        'product_appearance_status',
        'product_leakage_test_status',
        'line_leader_name',
        'operator_name',
        'remarks',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'filling_range_min' => 'decimal:2',
            'filling_range_max' => 'decimal:2',
            'density' => 'decimal:4',
            'density_not_applicable' => 'boolean',
            'coding_operator_na_primary' => 'boolean',
            'coding_operator_na_secondary' => 'boolean',
            'coding_operator_na_tersier' => 'boolean',
            'average_of_empty_bottle_weight' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    public function batch()
    {
        return $this->belongsTo(IpcBatch::class, 'ipc_batch_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
