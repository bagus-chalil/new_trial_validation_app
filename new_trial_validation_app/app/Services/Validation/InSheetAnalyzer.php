<?php

namespace App\Services\Validation;

use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\Product;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Read-only analysis of the "IN" sheet of `DB Validation.xlsx` (the NPD
 * tracker) against the central master. Writes nothing: it only reports, per
 * row, how the row would map to a Validation Assessment and what blocks it
 * under the rules the Assessment form enforces today (scope required, FG
 * required for Medium / High, packaging from the master).
 *
 * Column indexes are those of the sheet (0-based); the header row is checked
 * first so a re-laid-out sheet aborts instead of being misread.
 */
class InSheetAnalyzer
{
    private const HEADER_ROW = 9;

    private const FIRST_DATA_ROW = 10;

    /** Similarity (token Jaccard) from which a name is offered as a *suggested* FG, never applied. */
    public const SUGGEST_THRESHOLD = 0.8;

    /** @var array<string, list<string>> normalized FG name => fg codes */
    private array $fgByName = [];

    /** @var list<array{0: string, 1: string, 2: array<int|string, int>}> */
    private array $fgTokens = [];

    /** @var array<string, int> */
    private array $productByName = [];

    /** @var array<string, int> */
    private array $productByCode = [];

    /** @var array<string, bool> */
    private array $packagingOptions = [];

    /** @var array<string, bool> */
    private array $existing = [];

    /**
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function analyze(string $path, string $sheet = 'IN'): array
    {
        $this->loadMaster();

        $spreadsheet = IOFactory::load($path);
        $ws = $spreadsheet->getSheetByName($sheet) ?? throw new RuntimeException("Sheet '{$sheet}' not found.");
        $header = $ws->rangeToArray('A'.self::HEADER_ROW.':AZ'.self::HEADER_ROW, null, false, false)[0];
        foreach ([17 => 'product name', 21 => 'risk', 16 => 'clients'] as $index => $label) {
            if (! str_contains(strtolower((string) ($header[$index] ?? '')), $label)) {
                throw new RuntimeException("Unexpected header at column {$index}: expected '{$label}', got '".trim((string) ($header[$index] ?? ''))."'. The sheet layout changed.");
            }
        }

        $rows = [];
        $seen = [];
        $last = $ws->getHighestDataRow();
        for ($n = self::FIRST_DATA_ROW; $n <= $last; $n++) {
            $r = $ws->rangeToArray('A'.$n.':AZ'.$n, null, false, false)[0];
            $name = trim(preg_replace('/\s+/', ' ', (string) ($r[17] ?? '')) ?? '');
            if ($name === '') {
                continue;
            }

            $rows[] = $this->analyzeRow($n, $r, $name, $seen);
        }

        return ['rows' => $rows, 'summary' => $this->summarize($rows)];
    }

    /**
     * @param  array<int, mixed>  $r
     * @param  array<string, int>  $seen
     * @return array<string, mixed>
     */
    private function analyzeRow(int $n, array $r, string $name, array &$seen): array
    {
        $key = $this->norm($name);
        $client = trim((string) ($r[16] ?? ''));
        $statusRaw = trim((string) ($r[13] ?? ''));
        $risk = match (strtoupper(trim((string) ($r[21] ?? '')))) {
            'LOW' => 'Low', 'MED', 'MEDIUM' => 'Medium', 'HIGH' => 'High', default => null,
        };
        $packaging = trim((string) ($r[15] ?? ''));
        $receive = $this->date($r[22] ?? null);
        $scopeHint = trim((string) ($r[35] ?? ''));
        $note = trim(preg_replace('/\s+/', ' ', (string) ($r[24] ?? '')) ?? '');

        $codes = $this->fgByName[$key] ?? [];
        $fgExact = count($codes) === 1 ? $codes[0] : null;
        [$suggest, $score] = $fgExact === null ? $this->suggest($key) : [null, 1.0];
        $productId = $fgExact !== null ? ($this->productByCode[$fgExact] ?? null) : null;
        $productId ??= $this->productByName[$key] ?? null;

        $blocking = [];
        $info = [];
        if ($client === '') {
            $blocking[] = 'client_missing';
        }
        if ($receive === null) {
            $blocking[] = 'receive_date_missing';
        }
        if ($packaging === '' || ! isset($this->packagingOptions[$packaging])) {
            $blocking[] = $packaging === '' ? 'packaging_missing' : 'packaging_not_in_master';
        }
        // The sheet has no validation scope; the form requires at least one.
        $blocking[] = 'scope_missing';
        if ($risk === null) {
            $info[] = 'risk_blank_defaults_medium';
        }
        if (($risk ?? 'Medium') !== 'Low' && $fgExact === null) {
            $blocking[] = $suggest !== null ? 'fg_needs_verification' : 'fg_not_found';
        }
        if (preg_match('/tidak perlu trial|no (need )?trial|n\/a need trial/i', $note)) {
            $info[] = 'no_trial_needed';
        }
        if ($scopeHint !== '') {
            $info[] = 'has_trial_category_text';
        }

        $verdict = 'importable_after_fixes';
        if (strcasecmp($statusRaw, 'Drop') === 0) {
            $verdict = 'skip_drop';
        } elseif (isset($seen[$key.'|'.$client])) {
            $verdict = 'skip_duplicate_in_file';
        } elseif (isset($this->existing[$key]) || isset($this->existing[$this->norm(mb_substr($name, 0, 255))])) {
            $verdict = 'skip_already_assessed';
        }
        $seen[$key.'|'.$client] ??= $n;

        return [
            'row' => $n,
            'client' => $client,
            'product_name' => $name,
            'status' => $statusRaw,
            'source' => trim((string) ($r[14] ?? '')),
            'qco_link' => trim(preg_replace('/\s+/', ' ', (string) ($r[20] ?? '')) ?? ''),
            'note' => $note,
            'trial_category' => $scopeHint,
            'sales_date' => $this->date($r[13] ?? null),
            'sales_month' => $this->salesMonth($r[13] ?? null),
            'risk' => $risk,
            'packaging_type' => $packaging,
            'qty_po' => is_numeric($r[19] ?? null) ? (int) $r[19] : null,
            'receive_date' => $receive,
            'fg_exact' => $fgExact,
            'fg_suggested' => $suggest,
            'fg_score' => $suggest !== null ? round($score, 2) : null,
            'product_id' => $productId,
            'blocking' => $blocking,
            'info' => $info,
            'verdict' => $verdict,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function summarize(array $rows): array
    {
        $count = fn (callable $f): int => count(array_filter($rows, $f));
        $summary = [
            'rows_read' => count($rows),
            'fg_exact_name_match' => $count(fn ($r) => $r['fg_exact'] !== null),
            'fg_suggested_only (>=0.8, perlu verifikasi)' => $count(fn ($r) => $r['fg_exact'] === null && $r['fg_suggested'] !== null),
            'fg_not_found' => $count(fn ($r) => $r['fg_exact'] === null && $r['fg_suggested'] === null),
            'linked_to_existing_product' => $count(fn ($r) => $r['product_id'] !== null),
            'skip_drop' => $count(fn ($r) => $r['verdict'] === 'skip_drop'),
            'skip_duplicate_in_file' => $count(fn ($r) => $r['verdict'] === 'skip_duplicate_in_file'),
            'skip_already_assessed' => $count(fn ($r) => $r['verdict'] === 'skip_already_assessed'),
            'candidates (tidak di-skip)' => $count(fn ($r) => str_starts_with($r['verdict'], 'importable')),
            'no_trial_needed_note' => $count(fn ($r) => in_array('no_trial_needed', $r['info'], true)),
        ];

        $blockers = [];
        foreach ($rows as $r) {
            if (! str_starts_with($r['verdict'], 'importable')) {
                continue;
            }
            foreach ($r['blocking'] as $b) {
                $blockers[$b] = ($blockers[$b] ?? 0) + 1;
            }
        }
        ksort($blockers);
        foreach ($blockers as $b => $c) {
            $summary['blocker: '.$b] = $c;
        }
        $summary['candidates_with_no_blocker'] = $count(fn ($r) => str_starts_with($r['verdict'], 'importable') && $r['blocking'] === []);

        return $summary;
    }

    private function loadMaster(): void
    {
        // The analyzer may be reused (several analyze() calls): start from a clean slate.
        $this->fgByName = [];
        $this->fgTokens = [];
        $this->productByName = [];
        $this->productByCode = [];
        $this->packagingOptions = [];
        $this->existing = [];

        foreach (MdFinishedGood::query()->whereNull('deleted_at')->get(['fg_code', 'name']) as $fg) {
            $key = $this->norm((string) $fg->name);
            $this->fgByName[$key][] = (string) $fg->fg_code;
            $this->fgTokens[] = [(string) $fg->fg_code, (string) $fg->name, array_flip(explode(' ', $key))];
        }
        foreach (Product::query()->whereNull('deleted_at')->where('is_active', 1)->get(['id', 'product_name', 'finish_good_code']) as $p) {
            $this->productByName[$this->norm((string) $p->product_name)] ??= (int) $p->id;
            $code = (string) $p->finish_good_code;
            if ($code !== '') {
                $this->productByCode[$code] ??= (int) $p->id;
            }
        }
        foreach (MasterOption::query()->where('type', 'product_type')->where('is_active', 1)->whereNull('deleted_at')->pluck('name') as $name) {
            $this->packagingOptions[(string) $name] = true;
        }
        foreach (ValidationAssessment::query()->whereNull('deleted_at')->pluck('product_name') as $name) {
            $this->existing[$this->norm((string) $name)] = true;
        }
        // The Assessment keeps the master product's name, so the name typed in the
        // sheet (kept as sku_name) must count as "already assessed" too.
        foreach (ValidationAssessmentExtra::query()->whereNotNull('sku_name')->pluck('sku_name') as $name) {
            $this->existing[$this->norm((string) $name)] = true;
        }
    }

    /** @return array{0: string|null, 1: float} */
    private function suggest(string $key): array
    {
        $tokens = array_flip(explode(' ', $key));
        $best = [null, 0.0];
        foreach ($this->fgTokens as [$code, , $other]) {
            $inter = count(array_intersect_key($tokens, $other));
            if ($inter === 0) {
                continue;
            }
            $score = $inter / (count($tokens) + count($other) - $inter);
            if ($score > $best[1]) {
                $best = [$code, $score];
            }
        }

        return $best[1] >= self::SUGGEST_THRESHOLD ? $best : [null, $best[1]];
    }

    private function norm(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower($s)));
    }

    private function date(mixed $value): ?string
    {
        if (is_numeric($value) && (float) $value > 20000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            return substr($value, 0, 10);
        }

        return null;
    }

    private function salesMonth(mixed $value): ?string
    {
        $date = $this->date($value);

        return $date === null ? null : substr($date, 0, 7);
    }
}
