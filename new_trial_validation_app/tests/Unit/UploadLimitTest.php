<?php

use App\Support\ProjectOptions;

test('the PHP upload limits shipped with the app allow the largest project file', function () {
    $ini = parse_ini_file(dirname(__DIR__, 2).'/public/.user.ini');

    expect(ini_parse_quantity($ini['upload_max_filesize']))->toBeGreaterThanOrEqual(ProjectOptions::MAX_UPLOAD_BYTES)
        ->and(ini_parse_quantity($ini['post_max_size']))->toBeGreaterThan(ini_parse_quantity($ini['upload_max_filesize']));
});
