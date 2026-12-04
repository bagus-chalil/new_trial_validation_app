<?php

return [
    'title' => 'Quality Overview',
    'subtitle' => 'One screen for the whole quality lifecycle: PIE, Trial, IM and IPC. Every number is computed from the source transactions.',
    'open_readiness' => 'Open Product Readiness',
    'open_journey' => 'Product Journey',
    'ipc_unavailable' => 'IPC data cannot be read right now. IPC figures are incomplete.',
    'updated' => 'Updated :time',

    'kpi' => [
        'tracked' => 'FG tracked',
        'trial' => 'Trials running',
        'im' => 'IM effective',
        'ipc' => 'IPC active',
        'attention' => 'Needs attention',
        'loops' => 'Open feedback loops',
        'ipc_issue' => 'IPC results FAIL / REVIEW',
        'low_risk' => 'Low Risk without a full trial',
    ],

    'lifecycle' => [
        'title' => 'Quality lifecycle',
        'subtitle' => 'Distribution of FG status at each stage. Click a stage to open the pre-filtered matrix.',
        'pie' => 'PIE Project',
        'trial' => 'Trial Validation',
        'im' => 'Work Instruction (QA)',
        'ipc' => 'In-Process Control',
        'feedback' => 'Quality Surveillance: Deviation / NCR → Assessment → Improvement → Revalidation → IM revision (conditional)',
    ],

    'health' => [
        'title' => 'Flow health',
        'hint' => 'Average share of FG that passed each gate. A reading aid, not an official KPI.',
        'gate' => [
            'pie' => 'Plan ready',
            'trial' => 'Trial passed',
            'im' => 'IM effective',
            'ipc' => 'IPC running',
        ],
    ],

    'attention' => [
        'title' => 'Needs attention',
        'subtitle' => 'Simple rules computed from the data, not an AI guess.',
        'empty' => 'Nothing needs attention right now.',
        'more' => '+:count more FG',
        'severity' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Info'],
        'ipc_fail' => [
            'title' => 'IPC result FAIL',
            'hint' => 'An IPC run has an IM rule result of FAIL. Check it and consider a feedback loop.',
        ],
        'ipc_without_im' => [
            'title' => 'IPC running without an effective IM',
            'hint' => 'An active run, but there is no effective IM to pin.',
        ],
        'loop_open' => [
            'title' => 'Open feedback loops',
            'hint' => 'A quality follow-up has not been closed yet.',
        ],
        'trial_stuck' => [
            'title' => 'Trial needs follow-up',
            'hint' => 'The latest trial needs revision, was rejected, or failed.',
        ],
        'ready_for_im' => [
            'title' => 'Ready for an IM',
            'hint' => 'The trial passed, but no IM has been issued.',
        ],
        'ready_for_ipc' => [
            'title' => 'IM effective, IPC not started',
            'hint' => 'The product is ready to produce with an effective IM.',
        ],
    ],

    'ai' => [
        'title' => 'AI monitor',
        'subtitle' => 'Reads the numbers above in plain language. It only helps reading; the AI does not calculate or decide.',
        'button' => 'Write AI summary',
        'button_again' => 'Write again',
        'busy' => 'AI is reading...',
        'wait_hint' => 'Can take 1-2 minutes (the AI server handles one request at a time).',
        'label' => 'AI summary (suggestion)',
        'disabled' => 'The AI summary is not enabled on this server. The "Needs attention" list still applies.',
        'cached' => 'From the last summary (data unchanged)',
    ],

    'facts' => [
        'tracked' => ':count FG are tracked.',
        'stages' => 'Trials are running for :trial FG, an IM is effective for :im FG, and IPC is active for :ipc FG.',
        'health' => 'The flow health score (average share of FG passing each gate) is :score out of 100.',
        'ipc_unavailable' => 'IPC data cannot be read right now, so the IPC figures are incomplete.',
        'loops' => ':count quality feedback loops are still open.',
        'ipc_outcomes' => 'IPC results against the IM: :fail FAIL and :review REVIEW.',
        'attention' => ':label: :count FG (example codes: :codes).',
        'no_attention' => 'No FG meets the attention rules.',
        'watch' => ':count trials have waited longer than the slow threshold learned from history (example codes: :codes).',
    ],

    // Process watch: advisory only, no automatic notification.
    'watch' => [
        'title' => 'Process watch',
        'subtitle' => 'Trials waiting longer than 90% of earlier cases at the same stage. A note to look at, it sends no notification.',
        'empty' => 'No trial is waiting longer than usual.',
        'no_baseline' => 'Not enough history yet to compare process times.',
        'review' => 'Waiting for :department review',
        'approval' => 'Waiting for final approval',
        'waited' => 'for :hours h',
        'usual' => 'slow threshold :slow h, usually :typical h',
        'more' => '+:count more trials',
        'stalled' => 'Stalled: :count trials waiting more than :ratio times the slow threshold (often stale data worth checking or cleaning).',
        'stalled_more' => '+:count more stalled trials',
        'empty_recent' => 'No trial has newly passed the slow threshold.',
    ],
];
