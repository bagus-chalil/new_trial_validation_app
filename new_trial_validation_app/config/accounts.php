<?php

return [
    /*
    | Accounts with no login and no activity for this many days are switched
    | off by `php artisan users:deactivate-inactive` (reversible from
    | Admin > Users; Admin and Super Admin accounts are never touched).
    */
    'inactive_days' => (int) env('ACCOUNT_INACTIVE_DAYS', 30),
];
