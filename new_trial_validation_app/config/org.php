<?php

return [

    /*
     | Optional staff list used only to suggest where an account belongs:
     | a JSON array of [division, team, part, full name, short name]. It holds
     | personal data, so it lives on the server and never in the repository.
     */
    'directory' => env('ORG_DIRECTORY_PATH', storage_path('app/private/org_directory.json')),

];
