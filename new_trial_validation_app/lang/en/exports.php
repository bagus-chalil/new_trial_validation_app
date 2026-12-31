<?php

// PDF (resources/views/pdf/*) and Excel exports. On-screen terms are reused
// from report.php / line_config.php; only export-specific text lives here.
return [
    // Carbon translatedFormat() patterns (App\Services\Pdf\ExportFormat).
    'formats' => [
        'datetime' => 'F j, Y, H:i',
        'date' => 'j M Y',
    ],

    'titles' => [
        'approved' => 'Approved Report',
        'rejected' => 'Rejected Report',
        'trial_summary' => 'Trial Summary Report',
        'department_review' => 'Department Review Report',
        'audit_print_log' => 'Audit Print Log',
        'line_config_version' => 'Line Configuration Report — :code (v:version)',
    ],

    'columns' => [
        'fg_code' => 'FG Code',
        'approved_date' => 'Approved Date',
        'rejected_date' => 'Rejected Date',
        'reason' => 'Reason / Final Remark',
        'printed_by' => 'Printed By',
        'printed_at' => 'Printed At',
        'report_type' => 'Report Type',
        'review_status' => 'Review Status',
        'pending_department' => 'Pending Department',
        'current_step' => 'Current Step',
        'created_date' => 'Created Date',
    ],

    'empty' => [
        'approved' => 'No approved reports yet.',
        'rejected' => 'No rejected reports yet.',
        'trial_summary' => 'No trial data.',
        'department_review' => 'No department review data yet.',
        'audit_print_log' => 'No audit print log entries yet.',
    ],

    'default_report_type' => 'Report',

    'attachments' => [
        'file_not_found' => 'File not found',
        'number' => 'Attachment :number',
        'printed_after' => 'Attachment :number, printed on the pages behind',
        'open_in_app' => 'Open it in the app',
        'unreadable' => 'This file could not be added to the print (damaged or protected by a password).',
        'open_reference' => 'Open it in the app: :reference',
    ],

    'line_config' => [
        'version' => 'Version :version',
        'locked' => 'Locked (read-only)',
        'latest' => 'Latest',
        'return_prod' => 'Return (PROD)',
        'yes' => 'Yes',
    ],

    'excel' => [
        'sheets' => [
            'info' => 'Trial Info',
            'bom' => 'BOM',
            'timeline' => 'Timeline',
            'validation' => 'Validation',
            'weighing' => 'Weighing',
            'review' => 'Department Review',
            'decision' => 'Decision',
        ],
        'info_title' => 'Trial Information',
        'section' => 'Section',
        'reviewer' => 'Reviewer',
        'no_data' => 'No data.',
    ],

    'journey' => [
        'title' => 'Product Journey',
        'case' => 'Case',
        'type' => 'Type',
        'product' => 'Product',
        'fg' => 'FG Code',
        'cohort' => 'Cohort',
        'status' => 'Case status',
        'risk' => 'Risk',
        'summary' => 'Summary',
        'attempts' => 'Trial attempts',
        'results' => 'Result per attempt',
        'avg' => 'Average lead time (days)',
        'first' => 'First trial date',
        'timeline' => 'Cross-module timeline',
        'trials' => 'Trial attempts',
        'ipc' => 'IPC batches',
        'date' => 'Date',
        'module' => 'Module',
        'item' => 'Document',
        'detail' => 'Detail',
        'st' => 'Status',
        'lead' => 'Lead time (days)',
        'line' => 'Line Configuration',
        'batch' => 'Batch',
        'run' => 'Run ID',
        'fgb' => 'FG batch',
        'stage' => 'Stage',
        'imsnap' => 'Pinned IM',
        'outcome' => 'IM outcome',
        'empty' => 'No data yet.',
        'note' => 'Stakeholder summary. Contains no personal names or internal notes.',
        'kinds' => [
            'assessment' => 'Assessment',
            'plan' => 'Validation Plan',
            'tooling' => 'Check Tooling',
            'trial' => 'Trial',
            'mixing' => 'Mixing',
            'qco' => 'QCO',
            'im' => 'IM',
            'ipc' => 'IPC',
        ],
    ],
];
