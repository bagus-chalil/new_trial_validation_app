<?php

namespace App\Services\Ai\Bot\Data;

use App\Models\User;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\InsightClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Finds rows by their content in the tables of TableCatalog. The AI may pick the tables and the words
 * (`POST /api/insights/scan`, names only, no data); the search itself is plain read-only SQL built here from
 * catalog columns, with the asker's own access rights and every word as a bound value. Without the AI the
 * words of the question are looked up in all tables, but then all of them must be in the same row.
 *
 * @phpstan-import-type Source from TableCatalog
 *
 * @phpstan-type Pick array{tables: list<string>, keywords: list<string>}
 * @phpstan-type ScanRow array{table: string, cells: list<array{column: string, value: string}>, trial_id: int|null}
 * @phpstan-type ScanResult array{state: 'ok'|'denied', tables: list<string>, keywords: list<string>, partial: bool, totals: array<string, int>, rows: list<ScanRow>}
 */
class TableScanner
{
    public const MAX_ROWS = 24;

    private const ROWS_PER_TABLE = 12;

    private const MAX_KEYWORDS = 6;

    private const MAX_VALUE = 160;

    /** Words that say what is wanted, not what is written in the data. */
    private const STOPWORDS = [
        'apa', 'apakah', 'siapa', 'mana', 'dimana', 'kapan', 'kenapa', 'mengapa', 'bagaimana', 'gimana', 'berapa', 'yang', 'dan', 'atau', 'dari', 'untuk', 'dengan',
        'pada', 'oleh', 'ini', 'itu', 'ada', 'adalah', 'saja', 'aja', 'nya', 'dong', 'tolong', 'tlg', 'mohon', 'cari', 'carikan', 'cariin', 'cek', 'lihat', 'liat', 'tampilkan',
        'tunjukkan', 'kasih', 'tahu', 'tau', 'info', 'informasi', 'data', 'datanya', 'tabel', 'table', 'daftar', 'list', 'semua', 'jumlah', 'total', 'nama', 'namanya', 'kode',
        'kodenya', 'nomor', 'nomornya', 'detail', 'detailnya', 'punya', 'milik', 'tentang', 'soal', 'saya', 'mau', 'ingin', 'bisa', 'hari', 'sekarang', 'terbaru', 'supplier', 'vendor',
        'customer', 'klien', 'brand', 'merek', 'produk', 'product', 'mesin', 'line', 'master', 'status', 'statusnya', 'trial', 'bulk', 'the', 'what', 'who', 'which', 'where', 'when',
        'how', 'many', 'much', 'find', 'search', 'show', 'for', 'with', 'and', 'from', 'about', 'please', 'tell', 'name', 'code', 'number', 'are', 'does', 'trials', 'all', 'sudah', 'telah', 'there',
    ];

    public function __construct(private readonly TableCatalog $catalog, private readonly InsightClient $insights) {}

    public function enabled(): bool
    {
        return (bool) config('ai.bot_scan.enabled');
    }

    /**
     * A pick reduced to what the catalog knows, or null when nothing usable is left (also used for remembered picks).
     *
     * @param  array<string, mixed>  $raw
     * @return Pick|null
     */
    public function clean(array $raw): ?array
    {
        $tables = array_values(array_unique(array_filter((array) ($raw['tables'] ?? []), 'is_string')));
        if ($tables === [] || array_diff($tables, array_keys($this->catalog->sources())) !== []) {
            return null;
        }

        $keywords = [];
        foreach ((array) ($raw['keywords'] ?? []) as $word) {
            $word = is_scalar($word) ? mb_substr(trim((string) $word), 0, 60) : '';
            if (mb_strlen($word) >= 2 && ! in_array(mb_strtolower($word), array_map('mb_strtolower', $keywords), true)) {
                $keywords[] = $word;
            }
        }

        return ['tables' => array_slice($tables, 0, 3), 'keywords' => array_slice($keywords, 0, self::MAX_KEYWORDS)];
    }

    /**
     * Ask the AI where to look. Null = AI off, busy, unsure, or the question is about something else.
     *
     * @return Pick|null
     */
    public function pick(User $user, string $question): ?array
    {
        if (! $this->enabled() || ! config('ai.insights.enabled')) {
            return null;
        }

        $question = mb_substr(BotLlmRouter::mask($question), 0, 500);
        $cacheKey = 'bot-scan-pick:'.sha1(mb_strtolower($question));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->clean($cached);
        }

        $limiterKey = 'bot-scan:user:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('ai.bot_scan.per_minute'))) {
            return null;
        }
        RateLimiter::hit($limiterKey, 60);

        // The Ollama server is serial: wait briefly for a running request, then give up quietly.
        $lock = Cache::lock('vision-ollama-bot-route', (int) config('ai.bot_scan.timeout') + 10);
        try {
            $lock->block((int) config('ai.bot_scan.lock_wait_seconds'));
        } catch (LockTimeoutException) {
            return null;
        }

        try {
            $result = $this->insights->scan($question, $this->catalog->forPrompt(), (int) config('ai.bot_scan.timeout'));
        } finally {
            $lock->release();
        }

        if (! $result['ok'] || $result['confidence'] < (float) config('ai.bot_scan.min_confidence')) {
            return null;
        }
        $pick = $this->clean($result);
        if ($pick !== null) {
            Cache::put($cacheKey, $pick, (int) config('ai.bot_scan.cache_seconds'));
        }

        return $pick;
    }

    /** @return list<string> the words of a question that may be written in the data */
    public static function keywords(string $question): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}.\/_-]*/u', BotLlmRouter::mask($question), $m);
        $words = array_map(fn (string $w) => rtrim($w, '.-_/'), $m[0]);
        $words = array_filter($words, fn (string $w) => mb_strlen($w) >= (preg_match('/\d/', $w) === 1 ? 2 : 3) && ! in_array(mb_strtolower($w), self::STOPWORDS, true));

        return array_slice(array_values(array_unique($words)), 0, self::MAX_KEYWORDS);
    }

    /**
     * Search the picked tables; when they hold nothing for these words, look in all the others.
     *
     * @param  Pick  $pick
     * @return ScanResult
     */
    public function run(User $user, array $pick): array
    {
        $result = $this->search($user, $pick['tables'], $pick['keywords'], true);
        if ($result['rows'] === [] && $pick['keywords'] !== []) {
            $wider = $this->everywhere($user, $pick['keywords']);
            if ($wider !== null) {
                return $wider;
            }
        }

        return $result;
    }

    /**
     * Every table the user may read, for rows that hold all of the words. Null when there are none.
     *
     * @param  list<string>  $keywords
     * @return ScanResult|null
     */
    public function everywhere(User $user, array $keywords): ?array
    {
        // One short plain word ("next") is written in too many places to mean anything.
        $tooVague = count($keywords) === 1 && mb_strlen($keywords[0]) < 5 && preg_match('/\d/', $keywords[0]) !== 1;
        if ($keywords === [] || $tooVague || ! $this->enabled()) {
            return null;
        }
        $result = $this->search($user, array_keys($this->catalog->sources()), $keywords, false);

        return $result['rows'] === [] ? null : $result;
    }

    /**
     * @param  list<string>  $tables
     * @param  list<string>  $keywords
     * @return ScanResult
     */
    private function search(User $user, array $tables, array $keywords, bool $allowPartial): array
    {
        $found = $totals = $searched = [];
        foreach ($tables as $name) {
            $source = $this->catalog->sources()[$name];
            $query = $source['query']($user);
            if ($query === null) {
                continue;
            }
            $searched[] = $name;
            try {
                [$rows, $total] = $this->rows($name, $source, $query, $keywords, count($keywords));
            } catch (Throwable $e) {
                // Only the IPC database is allowed to be away; anything else is a real bug.
                if ($name !== 'ipc_batches') {
                    throw $e;
                }

                continue;
            }
            if ($total > 0) {
                $found[$name] = $rows;
                $totals[$name] = $total;
            }
        }

        $partial = false;
        if ($found === [] && $allowPartial && count($keywords) > 1) {
            foreach ($searched as $name) {
                if ($name === 'ipc_batches') {
                    continue;
                }
                $source = $this->catalog->sources()[$name];
                /** @var Builder $query */
                $query = $source['query']($user);
                [$rows, $total] = $this->rows($name, $source, $query, $keywords, intdiv(count($keywords) + 1, 2));
                if ($total > 0) {
                    [$found[$name], $totals[$name], $partial] = [$rows, $total, true];
                }
            }
        }

        return [
            'state' => $searched === [] ? 'denied' : 'ok',
            'tables' => $found === [] ? $searched : array_keys($found),
            'keywords' => $keywords,
            'partial' => $partial,
            'totals' => $totals,
            'rows' => $this->share($found),
        ];
    }

    /**
     * Rows of one table that hold at least `$needed` of the words, best match first, then newest.
     *
     * @param  Source  $source
     * @param  list<string>  $keywords
     * @return array{0: list<ScanRow>, 1: int}
     */
    private function rows(string $name, array $source, Builder $query, array $keywords, int $needed): array
    {
        $tests = $bindings = [];
        $vocabulary = $this->catalog->values($name);
        foreach ($keywords as $word) {
            $like = '%'.addcslashes(mb_strtolower($word), '%_\\').'%';
            // "SC13" also finds "SC-13": for codes, spaces and dashes do not count.
            $plain = preg_match('/\d/', $word) === 1 ? preg_replace('/[\s-]+/u', '', mb_strtolower($word)) : null;
            $any = [];
            // A short status word ("OK", "YES") means that status, not every text with these letters in it.
            $asValue = array_keys(array_filter($vocabulary, fn (array $values) => in_array(mb_strtolower($word), array_map('mb_strtolower', $values), true)));
            foreach ($source['columns'] as $key => $column) {
                if ($asValue !== [] && mb_strlen($word) <= 3) {
                    if (in_array($key, $asValue, true)) {
                        $any[] = "LOWER(TRIM({$column})) = ?";
                        $bindings[] = mb_strtolower($word);
                    }

                    continue;
                }
                $any[] = "LOWER({$column}) LIKE ?".self::escapeSql();
                $bindings[] = $like;
                if ($plain !== null && mb_strlen($plain) >= 4) {
                    $any[] = "REPLACE(REPLACE(LOWER({$column}), '-', ''), ' ', '') LIKE ?".self::escapeSql();
                    $bindings[] = '%'.addcslashes($plain, '%_\\').'%';
                }
            }
            $tests[] = 'CASE WHEN '.implode(' OR ', $any).' THEN 1 ELSE 0 END';
        }

        if ($tests !== []) {
            $score = '('.implode(' + ', $tests).')';
            $query->whereRaw($score.' >= ?', [...$bindings, $needed]);
        }
        $total = (clone $query)->count();
        if ($total === 0) {
            return [[], 0];
        }

        foreach ($source['columns'] as $alias => $column) {
            $query->selectRaw($column.' as c_'.$alias);
        }
        if (isset($source['trial'])) {
            $query->selectRaw($source['trial'].' as trial_ref');
        }
        if ($tests !== [] && $needed < count($keywords)) {
            $query->orderByRaw('('.implode(' + ', $tests).') DESC', $bindings);
        }
        if (count($keywords) === 1) {
            // The code or name itself comes before everything that merely contains it.
            $same = array_map(fn (string $c) => "LOWER({$c}) = ?", array_values($source['columns']));
            $query->orderByRaw('CASE WHEN '.implode(' OR ', $same).' THEN 0 ELSE 1 END', array_fill(0, count($same), mb_strtolower($keywords[0])));
        }

        $columns = array_keys($source['columns']);
        $rows = $query->orderByDesc($source['order'])->limit(self::ROWS_PER_TABLE)->get()->map(function (object $r) use ($name, $columns) {
            $cells = [];
            foreach ($columns as $column) {
                $value = self::value($r->{'c_'.$column});
                if ($value !== '') {
                    $cells[] = ['column' => $column, 'value' => $value];
                }
            }

            return ['table' => $name, 'cells' => $cells, 'trial_id' => isset($r->trial_ref) ? (int) $r->trial_ref : null];
        });

        return [array_values($rows->all()), $total];
    }

    /**
     * SQLite has no default escape character for LIKE, MySQL uses the backslash.
     *
     * @return literal-string
     */
    private static function escapeSql(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? " ESCAPE '\\'" : '';
    }

    /** One readable line: JSON lists joined, midnight times dropped, long text cut. */
    private static function value(mixed $raw): string
    {
        $text = trim((string) $raw);
        if (str_starts_with($text, '[')) {
            $list = json_decode($text, true);
            if (is_array($list)) {
                $text = implode(', ', array_map(strval(...), array_filter($list, 'is_scalar')));
            }
        }
        $text = preg_replace(['/\s+/u', '/^(\d{4}-\d{2}-\d{2}) 00:00:00$/', '/^(-?\d+\.\d*?)0+$/', '/^(-?\d+)\.$/'], [' ', '$1', '$1', '$1'], $text) ?? $text;

        return mb_strlen($text) > self::MAX_VALUE ? mb_substr($text, 0, self::MAX_VALUE).'…' : $text;
    }

    /**
     * Every table that matched gets its turn, so one big table cannot push the others out.
     *
     * @param  array<string, list<ScanRow>>  $found
     * @return list<ScanRow>
     */
    private function share(array $found): array
    {
        $out = [];
        for ($i = 0; $i < self::ROWS_PER_TABLE; $i++) {
            foreach ($found as $name => $rows) {
                if (isset($rows[$i])) {
                    $out[$name][] = $rows[$i];
                    if (array_sum(array_map('count', $out)) >= self::MAX_ROWS) {
                        break 2;
                    }
                }
            }
        }

        return array_merge(...array_values($out));
    }
}
