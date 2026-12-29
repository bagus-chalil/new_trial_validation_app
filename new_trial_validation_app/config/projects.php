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
    | Read-only observers: departments / review units that follow projects from
    | Check Tooling to the end without taking part in the flow. They read the
    | Project portfolio, detail, Gantt, dashboard and every Check Tooling
    | request; they never create, edit or sign, and finance (Quotation & PO)
    | stays closed. `*` = every logged-in account (default since 2026-12-29,
    | asked for by PIE); a comma list such as `BM,PPIC` narrows it again.
    */
    'observer_departments' => array_values(array_filter(array_map(
        fn (string $v): string => strtoupper(trim($v)),
        explode(',', (string) env('PROJECT_OBSERVER_DEPARTMENTS', '*')),
    ))),
];
