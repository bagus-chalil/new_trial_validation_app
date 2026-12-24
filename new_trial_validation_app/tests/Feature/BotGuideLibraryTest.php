<?php

use App\Services\Ai\Bot\Guides\GuideLibrary;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** Every guide file is checked on its own, so `--filter=<area>` tests just that module. */
$areas = array_map(fn (string $f) => basename($f, '.php'), glob(dirname(__DIR__, 2).'/resources/ai/guides/*.php') ?: []);

test('guides are complete, in three languages and point to real pages', function (string $area) {
    $library = new GuideLibrary;
    $problems = [];
    $seen = (array) require resource_path("ai/guides/$area.php");
    expect($seen)->not->toBeEmpty();

    foreach (array_keys($seen) as $slug) {
        $g = $library->all()[$slug];
        $bad = function (string $what) use (&$problems, $slug) {
            $problems[] = "$slug: $what";
        };

        if ($g['area'] !== $area) {
            $bad("slug also used in {$g['area']}");
        }
        foreach (['id' => 3, 'en' => 2, 'ko' => 1] as $locale => $min) {
            if (trim($g['title'][$locale] ?? '') === '') {
                $bad("no title $locale");
            }
            if (count($g['ask'][$locale] ?? []) < $min || count($g['ask'][$locale] ?? []) > 8) {
                $bad("ask $locale needs $min-8 wordings");
            }
            foreach (['steps', 'notes'] as $list) {
                if (count($g[$list][$locale] ?? []) !== count($g[$list]['id'] ?? [])) {
                    $bad("$list $locale has another number of lines than id");
                }
            }
            foreach (['who', 'text'] as $text) {
                if (isset($g[$text]['id']) !== isset($g[$text][$locale])) {
                    $bad("$text $locale missing");
                }
            }
            $all = implode("\n", [$g['title'][$locale] ?? '', $g['who'][$locale] ?? '', $g['text'][$locale] ?? '', ...($g['steps'][$locale] ?? []), ...($g['notes'][$locale] ?? [])]);
            if (mb_strlen($all) > 1400) {
                $bad("answer $locale is ".mb_strlen($all).' characters');
            }
            if (preg_match('/[\w.+-]+@[\w-]+\.\w+|https?:\/\/|\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}/', $all)) {
                $bad("address in $locale");
            }
        }
        if (($g['steps']['id'] ?? []) === [] && ! isset($g['text']['id'])) {
            $bad('neither steps nor text');
        }
        if (count($g['steps']['id'] ?? []) > 9) {
            $bad('more than 9 steps');
        }
        if ($g['link'] !== null) {
            $route = Route::getRoutes()->getByName($g['link']);
            if ($route === null || ! in_array('GET', $route->methods(), true) || preg_match('/\{\w+\}/', $route->uri())) {
                $bad("link {$g['link']} is not a GET page without parameters");
            }
        }
        if ($g['can'] !== null && ! Gate::has($g['can'])) {
            $bad("unknown gate {$g['can']}");
        }
        if (count($g['related']) > 3) {
            $bad('more than 3 related');
        }
    }

    expect($problems)->toBe([]);
})->with($areas);

test('every example wording leads to its own guide', function (string $area) {
    $library = new GuideLibrary;
    $problems = [];
    foreach (array_keys((array) require resource_path("ai/guides/$area.php")) as $slug) {
        foreach (array_merge(...array_values($library->all()[$slug]['ask'])) as $wording) {
            $ranked = $library->rank($wording);
            if (array_key_first($ranked) !== $slug) {
                $problems[] = "\"$wording\" ($slug) -> ".json_encode(array_slice($ranked, 0, 2, true));
            }
        }
    }

    expect($problems)->toBe([]);
})->with($areas);

test('related guides exist', function () {
    $guides = (new GuideLibrary)->all();
    $missing = [];
    foreach ($guides as $slug => $guide) {
        foreach ($guide['related'] as $related) {
            if (! isset($guides[$related]) || $related === $slug) {
                $missing[] = "$slug -> $related";
            }
        }
    }

    expect($missing)->toBe([]);
});
