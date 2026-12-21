<?php

return [
    /*
    | Where the standalone Project Tracking app keeps its uploaded files
    | (its PT_FILES_DIR). Read-only source for `projects:import-legacy`.
    */
    'legacy_files_path' => env('PT_FILES_PATH', base_path('../Project-Tracking-PIE-Team/storage/files')),

    /*
    | Explicit name => user email map for legacy PIC/actor names that cannot be
    | matched automatically (exact, case-insensitive match on user name or
    | email). Unmapped names are kept as plain text and never create accounts.
    | Can also be supplied per run with --user-map=file.json.
    */
    'legacy_user_map' => [
        // 'Zahra' => 'zahra@cosmax.com',
    ],

    /*
    | Read-only observers (2026-12-21): departments / review units that follow
    | projects from Check Tooling to the end without taking part in the flow
    | (BM = brand managers). They read the Project portfolio, detail, Gantt,
    | dashboard and every Check Tooling request; they never create, edit or
    | sign, and finance (Quotation & PO) stays closed. Comma list in env.
    */
    'observer_departments' => array_values(array_filter(array_map(
        fn (string $v): string => strtoupper(trim($v)),
        explode(',', (string) env('PROJECT_OBSERVER_DEPARTMENTS', 'BM')),
    ))),
];
