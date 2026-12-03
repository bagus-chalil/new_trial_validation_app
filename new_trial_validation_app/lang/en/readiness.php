<?php

return [
    'title' => 'Product Readiness',
    'description' => 'One row per FG Code: PIE, Trial, IM, and IPC readiness. Click a cell or open a row to see its source documents.',
    'search' => 'Search FG Code or product name',
    'ipc_unavailable' => 'IPC data cannot be read right now. The IPC column is incomplete.',
    'empty' => 'No FG matches these filters yet.',
    'cards' => [
        'tracked' => 'FG tracked',
        'trial_in_review' => 'Trials in progress',
        'im_effective' => 'IM effective',
        'ipc_active' => 'IPC active',
    ],
    'columns' => [
        'fg' => 'FG Code',
        'pie' => 'PIE',
        'trial' => 'Trial',
        'im' => 'IM',
        'ipc' => 'IPC',
    ],
    'filters' => [
        'risk' => 'Risk',
        'cohort' => 'Cohort',
    ],
    'cohort' => [
        'eligible' => 'Eligible',
        'historical' => 'Historical',
    ],
    'state' => [
        'pie' => [
            'na' => 'N/A',
            'none' => 'No plan yet',
            'in_progress' => 'In progress',
            'ready' => 'Ready',
        ],
        'trial' => [
            'na' => 'N/A',
            'pending' => 'Not submitted',
            'in_review' => 'In review',
            'revision' => 'Revision required',
            'rejected' => 'Rejected',
            'waiting_client' => 'Waiting client',
            'fail' => 'Fail',
            'pass' => 'Pass',
            'pass_client' => 'Pass with client approval',
        ],
        'im' => [
            'not_issued' => 'Not issued',
            'draft' => 'Draft',
            'in_review' => 'In review',
            'scheduled' => 'Scheduled',
            'effective' => 'Effective',
            'superseded' => 'Superseded',
        ],
        'ipc' => [
            'unavailable' => 'Unavailable',
            'not_started' => 'Not started',
            'active' => 'Active',
            'complete' => 'Complete',
        ],
    ],
    'detail' => [
        'cases' => 'Cases',
        'trials' => 'Trials',
        'attempts' => ':count attempts',
        'im_revisions' => 'IM revisions',
        'ipc_batches' => 'IPC batches',
        'ipc_summary' => ':total batches, :active active',
        'ipc_last' => 'Latest: :batch (:stage)',
        'ipc_issues' => 'IM outcomes: :fail FAIL, :review REVIEW',
        'ipc_note' => 'Batch and Run ID details are on the Case page.',
        'none' => 'No source data.',
    ],

    'low_risk' => [
        'title' => 'Low Risk (managed separately)',
        'total' => 'Low Risk FG',
        'no_trial' => 'Without a trial',
        'avoided' => 'Validations avoided',
        'hint' => 'Avoided = Low Risk FG without a trial that is already in use (effective IM or an IPC batch).',
    ],
    'loops_open' => ':count open loop(s)',
];
