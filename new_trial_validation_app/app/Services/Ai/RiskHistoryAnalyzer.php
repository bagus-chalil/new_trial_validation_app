<?php

namespace App\Services\Ai;

use App\Models\Product;
use App\Models\RiskAssessment;
use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Validation\ClientDecisions;
use App\Services\Validation\IpcBatchLookup;
use App\Services\Validation\TrialOutcome;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "What happened before" for one Risk Assessment department card. Consumer only: similar older Journeys
 * (same FG, then same Bulk, then same customer + packaging type) are found and summarised into plain facts
 * here, the Vision Service (kind `risk_history_suggestion`) words them, and the text is advice only:
 * it never fills a card and never proposes a risk level. No person names are read (not the creator,
 * not the card closer); only the department's own free-text note of each old case is carried, cut short.
 *
 * An FG that is still pending (no Product, or a placeholder code such as N/A) cannot be matched by FG or
 * Bulk, so the search falls back to customer + packaging type. With nothing similar there is no AI call.
 */
class RiskHistoryAnalyzer
{
    public const SUBJECT = 'vd_risk_assessment';

    private const CACHE_SECONDS = 1800;

    private const MAX_CASES = 5;

    private const NOTE_CHARS = 200;

    private const NO_CODE = ['', 'N/A', 'NA', '-'];

    private const TIER_LABEL = ['fg' => 'FG sama', 'bulk' => 'Bulk sama', 'client' => 'customer dan jenis kemasan sama'];

    public function __construct(
        private readonly InsightClient $insights,
        private readonly IpcBatchLookup $ipc,
        private readonly DraftFeedbackLogger $feedback,
    ) {}

    /**
     * @return array{ok: bool, text?: string, error?: string, cached?: bool, draft_id?: int, none?: bool, cases?: list<array{id: int, no: string, tier: string}>}
     */
    public function analyze(ValidationCase $case, string $dept, string $locale, ?User $user = null): array
    {
        $similar = $this->similarCases($case, $dept);

        if ($similar === []) {
            return ['ok' => true, 'none' => true, 'text' => __('risk.ai.none'), 'cases' => []];
        }

        $facts = $this->facts($case, $dept, $similar);
        $cases = array_map(fn (array $s) => ['id' => $s['case']->id, 'no' => $s['case']->displayNo(), 'tier' => $s['tier']], $similar);
        $key = 'risk-history-ai:'.sha1($locale."\n".implode("\n", $facts));

        if (($cached = Cache::get($key)) !== null) {
            return ['ok' => true, 'text' => $cached, 'cached' => true, 'cases' => $cases] + $this->log($user, $case, $locale, $facts, $cached);
        }

        $result = $this->insights->summarize(InsightClient::KIND_RISK_HISTORY_SUGGESTION, $facts, $locale);

        if (! $result['ok']) {
            return ['ok' => false, 'error' => __('insight.errors.'.$result['code'])];
        }

        Cache::put($key, $result['text'], self::CACHE_SECONDS);

        return ['ok' => true, 'text' => $result['text'], 'cases' => $cases] + $this->log($user, $case, $locale, $facts, $result['text']);
    }

    /**
     * @param  list<string>  $facts
     * @return array{draft_id?: int}
     */
    private function log(?User $user, ValidationCase $case, string $locale, array $facts, string $text): array
    {
        $ra = RiskAssessment::query()->where('case_id', $case->id)->first();
        if ($user === null || $ra === null) {
            return [];
        }

        try {
            $row = $this->feedback->recordDraft($user, InsightClient::KIND_RISK_HISTORY_SUGGESTION, self::SUBJECT, (int) $ra->id, $locale, $facts, $text);

            return ['draft_id' => $row->id];
        } catch (\Throwable) {
            // Logging the draft must never break showing it (e.g. the table is not migrated yet).
            return [];
        }
    }

    /**
     * Similar older Journeys, strongest match first, at most MAX_CASES, each only once. A case with no
     * trial attempt and no Risk Assessment carries nothing to learn from and is skipped.
     *
     * @return list<array{case: ValidationCase, tier: string}>
     */
    public function similarCases(ValidationCase $case, string $dept): array
    {
        $out = [];
        $seen = [$case->id => true];

        foreach ($this->candidateIds($case) as $tier => $ids) {
            if ($ids === []) {
                continue;
            }

            $found = ValidationCase::query()->whereNull('deleted_at')->whereIn('id', $ids)->orderByDesc('id')->limit(30)->get();

            foreach ($found as $candidate) {
                if (isset($seen[$candidate->id]) || count($out) >= self::MAX_CASES) {
                    continue;
                }
                $seen[$candidate->id] = true;

                if ($this->hasHistory($candidate)) {
                    $out[] = ['case' => $candidate, 'tier' => $tier];
                }
            }
        }

        return $out;
    }

    /**
     * @return array{fg: list<int>, bulk: list<int>, client: list<int>}
     */
    private function candidateIds(ValidationCase $case): array
    {
        $case->loadMissing('product');
        $fg = $this->realFg($case);
        $ids = ['fg' => [], 'bulk' => [], 'client' => []];

        if ($fg !== null) {
            $ids['fg'] = $this->casesOfFgCodes([$fg]);

            $bulks = DB::table('md_fg_bulks')->where('fg_code', $fg)->pluck('bulk_code')->all();
            if ($bulks !== []) {
                $siblings = DB::table('md_fg_bulks')->whereIn('bulk_code', $bulks)->where('fg_code', '!=', $fg)->pluck('fg_code')->map(fn ($c) => (string) $c)->all();
                $ids['bulk'] = $this->casesOfFgCodes(array_values($siblings));
            }
        }

        $assessment = ValidationAssessment::query()->where('case_id', $case->id)->first();
        $client = trim((string) $assessment?->client);
        $packaging = trim((string) $assessment?->packaging_type);
        if ($client !== '' && $packaging !== '') {
            $ids['client'] = array_values(ValidationAssessment::query()->where('client', $client)->where('packaging_type', $packaging)->pluck('case_id')->map(fn ($v) => (int) $v)->all());
        }

        return $ids;
    }

    /** The FG code of a case, or null while it is pending (no product, or a placeholder such as N/A). */
    private function realFg(ValidationCase $case): ?string
    {
        $code = strtoupper(trim((string) $case->product?->finish_good_code));

        return in_array($code, self::NO_CODE, true) ? null : $code;
    }

    /**
     * @param  list<string>  $codes
     * @return list<int>
     */
    private function casesOfFgCodes(array $codes): array
    {
        $codes = array_values(array_filter(array_unique(array_map(fn ($c) => strtoupper(trim((string) $c)), $codes)), fn ($c) => ! in_array($c, self::NO_CODE, true)));
        if ($codes === []) {
            return [];
        }

        $productIds = Product::query()->whereIn('finish_good_code', $codes)->pluck('id');

        return array_values(ValidationCase::query()->whereNull('deleted_at')->whereIn('product_id', $productIds)->pluck('id')->map(fn ($v) => (int) $v)->all());
    }

    private function hasHistory(ValidationCase $case): bool
    {
        return RiskAssessment::query()->where('case_id', $case->id)->exists() || $this->attempts($case) !== [];
    }

    /**
     * @return list<Trial>
     */
    private function attempts(ValidationCase $case): array
    {
        $ids = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'trial')->pluck('ref_id')->filter()->all();

        return array_values(Trial::query()->whereNull('deleted_at')->whereIn('id', $ids)->orderBy('created_at')->orderBy('id')->get()
            ->filter(fn (Trial $t) => TrialOutcome::isAttempt($t))->all());
    }

    /**
     * @param  list<array{case: ValidationCase, tier: string}>  $similar
     * @return list<string>
     */
    public function facts(ValidationCase $case, string $dept, array $similar): array
    {
        $case->loadMissing('product');
        $facts = ['Departemen yang mengisi kartu: '.strtoupper(str_replace('_', '-', $dept)).'.'];

        $fg = $this->realFg($case);
        $name = trim((string) $case->product_name);
        $facts[] = $fg !== null
            ? 'Produk yang dinilai: FG '.$fg.($name !== '' ? ', '.$name : '').'.'
            : 'Produk yang dinilai'.($name !== '' ? ': '.$name : '').'; kode FG belum ada (N/A), jadi pencarian riwayat memakai Bulk atau customer dan jenis kemasan.';

        $assessment = ValidationAssessment::query()->where('case_id', $case->id)->first();
        if ($assessment !== null && trim((string) $assessment->packaging_type) !== '') {
            $facts[] = 'Jenis kemasan: '.trim((string) $assessment->packaging_type).'.';
        }

        $facts[] = 'Ditemukan '.count($similar).' kasus lama yang mirip.';

        foreach ($similar as $s) {
            array_push($facts, ...$this->caseFacts($s['case'], $s['tier'], $dept));
        }

        return $facts;
    }

    /**
     * @return list<string>
     */
    private function caseFacts(ValidationCase $old, string $tier, string $dept): array
    {
        $old->loadMissing('product');
        $no = $old->displayNo();
        $head = 'Kasus lama '.$no.' ('.self::TIER_LABEL[$tier].')';
        $out = [];

        $fg = $this->realFg($old);
        $name = trim((string) $old->product_name);
        $out[] = $head.': '.($fg !== null ? 'FG '.$fg.', ' : '').($name !== '' ? $name : 'tanpa nama produk').'.';

        $attempts = $this->attempts($old);
        if ($attempts !== []) {
            $last = end($attempts);
            $notOk = TrialResult::query()->where('trial_id', $last->id)->where('decision', 'NOT OK')->exists();
            $client = ClientDecisions::forTrials([$last->id])[$last->id] ?? null;
            $out[] = $no.': '.count($attempts).' percobaan trial, hasil terakhir '.TrialOutcome::result($last, $notOk, $client).' (status '.$last->progress_status.').';
        } else {
            $out[] = $no.': belum ada percobaan trial.';
        }

        $ra = RiskAssessment::query()->where('case_id', $old->id)->first();
        if ($ra !== null) {
            $out[] = $no.': risiko akhir '.($ra->isFinal() && $ra->final_risk ? $ra->final_risk : 'belum final').'.';

            $card = $ra->depts()->where('dept', $dept)->first();
            if ($card !== null && ($card->risk || $card->description || $card->trial_recommendation)) {
                $line = $no.': kartu '.strtoupper(str_replace('_', '-', $dept)).' risiko '.($card->risk ?: 'belum diisi');
                foreach (['description' => 'catatan', 'trial_recommendation' => 'rekomendasi trial'] as $field => $label) {
                    $text = $this->scrub(trim((string) preg_replace('/\s+/', ' ', (string) $card->{$field})));
                    if ($text !== '' && ! TextQuality::isJunk($text)) {
                        $line .= '; '.$label.': '.mb_substr($text, 0, self::NOTE_CHARS);
                    }
                }
                $out[] = $line.'.';
            }
        }

        $ipc = $this->ipc->forCase($old);
        if ($ipc['available'] && $ipc['batches'] !== []) {
            $fail = $review = 0;
            foreach ($ipc['batches'] as $b) {
                $set = array_column($b['im_outcomes'] ?? [], 'outcome');
                $fail += in_array('FAIL', $set, true) ? 1 : 0;
                $review += in_array('REVIEW', $set, true) ? 1 : 0;
            }
            $out[] = $no.': '.count($ipc['batches']).' batch IPC, '.$fail.' dengan outcome FAIL dan '.$review.' dengan outcome REVIEW.';
        }

        return $out;
    }

    /**
     * Masks e-mail addresses and the names of real users (full name, and each word of 4+ letters) in a
     * free-text note, so a person written into a department note never reaches the Vision Service.
     */
    public function scrub(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $text = preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[orang]', $text) ?? $text;

        foreach ($this->personNames() as $name) {
            $text = preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu', '[orang]', $text) ?? $text;
        }

        return $text;
    }

    /**
     * @return list<string> longest first
     */
    private function personNames(): array
    {
        return Cache::remember('risk-history-person-names', 600, function (): array {
            $names = [];
            foreach (User::query()->whereNull('deleted_at')->pluck('name') as $full) {
                $full = trim((string) $full);
                if (mb_strlen($full) >= 3) {
                    $names[$full] = true;
                }
                foreach (preg_split('/\s+/u', $full) ?: [] as $word) {
                    if (mb_strlen($word) >= 4) {
                        $names[$word] = true;
                    }
                }
            }
            $list = array_map('strval', array_keys($names));
            usort($list, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

            return $list;
        });
    }
}
