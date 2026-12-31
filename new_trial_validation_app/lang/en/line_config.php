<?php

return [
    'title' => 'Line Configuration Report',
    'dialog_title' => 'Line Configuration Report (Production)',
    'subtitle' => 'Production — line configuration, production standard, and :first → :second sign-off.',
    'empty' => 'No Line Configuration Report yet.',
    'no_data' => 'No data available.',

    'badge' => [
        'draft' => 'Draft',
        'signed_off' => 'Sign-off Complete',
        'in_approval' => 'Approval in Progress',
    ],

    'actions' => [
        'edit' => 'Edit Report',
        'create' => 'Create Line Configuration Report',
        'add_row' => 'Add Row',
        'remove_row' => 'Remove row',
        'insert_row_below' => 'Insert row below',
        'save' => 'Save Line Configuration Report',
        'save_draft' => 'Save Draft',
        'submit' => 'Save & Submit for Approval',
        'approve' => 'Approve',
        'mark_checked' => 'Mark as Checked',
        'return' => 'Return',
        'download_pdf' => 'PDF',
        'download_current_pdf' => 'Download PDF',
    ],

    'return_note' => [
        'title' => 'Returned for Revision',
        'approver' => 'Approver',
    ],

    'versions' => [
        'title' => 'Version History',
        'hint' => 'Returned versions are locked here — they can be downloaded but no longer edited.',
        'locked_at' => 'Locked :date',
    ],

    'sign_off' => [
        'title' => 'Sign-off',
        'select_user' => 'Select user...',
        'search_user' => 'Search user...',
        'no_eligible_users' => 'No users currently meet the team requirement for :lane. Configure this under Users & Access Rights or Approval Management.',
        'hint' => 'Saving with Save & Submit for Approval locks this form. No one needs to be picked: any eligible user signs :first first, then any eligible user signs :second. The date is recorded automatically when they sign. The form stays locked until it is returned.',
        'not_confirmed' => 'Not yet confirmed.',
        'confirmed_by' => 'Confirmed by :name',
        'confirmed_by_at' => 'Confirmed by :name on :date',
    ],

    'fields' => [
        'date' => 'Date',
        'client' => 'Customer',
        'validation' => 'Validation',
        'pic' => 'PIC',
        'operator' => 'Operator',
        'total' => 'Total',
        'setting' => 'Setting',
        'pass' => 'PASS',
        'ng' => 'NG',
        'ng_hint' => 'Calculated automatically as Total − Setting − PASS (may be adjusted manually if needed).',
        'opinion' => 'Opinion',
    ],

    'sections' => [
        'production_standard' => 'Production Standard',
        'line_configuration' => 'Line Configuration',
    ],

    'master_pick' => [
        'other' => 'Other (type manually)',
        'search' => 'Search master…',
        'manual_placeholder' => 'Type here',
    ],
    'columns' => [
        'line' => 'Line',
        'workers' => 'Workers',
        'capacity' => 'Capacity/Speed',
        'remark' => 'Remarks',
        'no' => 'No.',
        'equipment' => 'Equipment',
        'process' => 'Process',
        'worker' => 'Workers',
        'trial' => 'Trial',
    ],

    'validation' => [
        'rows_required' => 'At least one :section row must be filled in.',
        'row_field_required' => 'Row :position — :attribute is required.',
        'summary' => 'A draft may be incomplete. To submit for approval, every field is required, including both approvers.',
        'already_submitted' => 'This report has already been submitted for approval and cannot be turned back into a draft.',
        'draft_hint' => 'Approvers are only saved when submitting for approval.',
    ],

    'total_workers' => 'Total Workers',
    'total_workers_inline' => 'Total workers:',

    'trial_status' => [
        'pass' => 'Pass',
        'no_trial' => 'No Trial',
    ],

    'stage' => [
        'prepared' => 'Prepared (PIE)',
        'not_filled' => 'Not yet filled in',
        'not_assigned' => 'Not yet assigned',
        'not_submitted' => 'Not yet submitted',
        'waiting_any' => 'Awaiting any eligible user',
        'confirmed' => 'Confirmed',
        'waiting_for' => 'Awaiting :name',
        'awaiting_you' => 'Awaiting your action',
        'assigned_to' => 'Assigned to :name',
    ],

    'action_panel' => [
        'title' => 'Action Required: :lane',
        'description' => 'Confirm :lane for this report, or return it for revision.',
        'comment' => 'Comment',
        'comment_placeholder' => 'Comment (optional for confirmation, required for Return)...',
        'min_words' => 'Return requires at least :count words —',
    ],
];
