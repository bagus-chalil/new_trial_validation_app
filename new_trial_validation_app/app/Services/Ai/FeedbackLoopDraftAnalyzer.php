<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Models\ValidationCase;
use App\Models\ValidationFeedbackLoop;
use App\Services\Validation\IpcBatchLookup;
use Illuminate\Support\Facades\Cache;

/**
 * "Draf saran AI" for one open feedback loop. Consumer only: the facts below are computed here from
 * the loop, its IPC batch and the history of the same FG, then sent to the Vision Service (kind
 * `feedback_loop_draft`), which owns the prompt and refuses an answer that recommends approve /
 * reject / hold. The draft is advice text only: nothing here writes to the loop, the Case or IPC.
 * No person names are sent (opened_by / set_by names are never read).
 */
class FeedbackLoopDraftAnalyzer
{
    private const CACHE_SECONDS = 1800;

    private const NOTE_CHARS = 300;

    public function __construct(
        private readonly InsightClient $insights,
        private readonly IpcBatchLookup $ipc,
        private readonly DraftFeedbackLogger $feedback,
    ) {}

    /**
     * @return array{ok: bool, text?: string, error?: string, cached?: bool, draft_id?: int}
     */
    public function analyze(ValidationCase $case, ValidationFeedbackLoop $loop, string $locale, ?User $user = null): array
    {
        $facts = $this->facts($case, $loop);
        // Facts carry the loop's current state, so any change (new outcome, step done) changes the key.
        $key = 'loop-draft-ai:'.sha1($locale."\n".implode("\n", $facts));

        if (($cached = Cache::get($key)) !== null) {
            return ['ok' => true, 'text' => $cached, 'cached' => true] + $this->log($user, $case, $loop, $locale, $facts, $cached);
        }

        $result = $this->insights->summarize(InsightClient::KIND_FEEDBACK_LOOP_DRAFT, $facts, $locale);

        if (! $result['ok']) {
            return ['ok' => false, 'error' => __('insight.errors.'.$result['code'])];
        }

        Cache::put($key, $result['text'], self::CACHE_SECONDS);

        return ['ok' => true, 'text' => $result['text']] + $this->log($user, $case, $loop, $locale, $facts, $result['text']);
    }

    /**
     * @param  list<string>  $facts
     * @return array{draft_id?: int}
     */
    private function log(?User $user, ValidationCase $case, ValidationFeedbackLoop $loop, string $locale, array $facts, string $text): array
    {
        if ($user === null) {
            return [];
        }

        try {
            $row = $this->feedback->recordDraft($user, InsightClient::KIND_FEEDBACK_LOOP_DRAFT, 'vd_feedback_loop', (int) $loop->id, $locale, $facts, $text);

            return ['draft_id' => $row->id];
        } catch (\Throwable) {
            // Logging the draft must never break showing it (e.g. the table is not migrated yet).
            return [];
        }
    }

    /**
     * @return list<string>
     */
    public function facts(ValidationCase $case, ValidationFeedbackLoop $loop): array
    {
        $case->loadMissing('product');
        $fg = strtoupper(trim((string) $loop->fg_code));
        $facts = [];

        $trigger = match ($loop->trigger_type) {
            'ipc_fail' => 'hasil IPC FAIL',
            'ipc_review' => 'hasil IPC REVIEW',
            default => 'pembukaan manual (tanpa batch IPC)',
        };
        $facts[] = 'Feedback loop dibuka karena '.$trigger.'.';

        if ($fg !== '') {
            $name = trim((string) $case->product?->product_name);
            $facts[] = 'Produk FG '.$fg.($name !== '' ? ', '.$name : '').'.';
        }

        $note = trim((string) $loop->trigger_note);
        if ($note !== '' && ! TextQuality::isJunk($note)) {
            $facts[] = 'Catatan pembuka loop: '.mb_substr(preg_replace('/\s+/', ' ', $note), 0, self::NOTE_CHARS);
        }

        $ipc = $this->ipc->forCase($case);
        $batches = $ipc['available'] ? $ipc['batches'] : [];

        if ($loop->ipc_batch_no !== null) {
            $own = array_values(array_filter($batches, fn ($b) => (string) $b['no_batch'] === $loop->ipc_batch_no));
            array_push($facts, ...($own === []
                ? ['Data batch IPC '.$loop->ipc_batch_no.' tidak bisa dibaca saat ini.']
                : $this->batchFacts($own[0])));
        }

        array_push($facts, ...$this->historyFacts($batches, $loop));
        array_push($facts, ...$this->loopFacts($loop));

        return $facts;
    }

    /**
     * @param  array<string, mixed>  $batch
     * @return list<string>
     */
    private function batchFacts(array $batch): array
    {
        $out = [];
        $line = 'Batch IPC '.$batch['no_batch'].', tahap '.$batch['stage'];
        if (! empty($batch['flow_type'])) {
            $line .= ', alur '.$batch['flow_type'];
        }
        if (! empty($batch['mixing_date'])) {
            $line .= ', mixing '.$batch['mixing_date'];
        }
        if (! empty($batch['exp_date'])) {
            $line .= ', EXP '.$batch['exp_date'];
        }
        $out[] = $line.'.';

        $snapshot = $batch['im_snapshot'] ?? null;
        $out[] = is_array($snapshot)
            ? 'IM yang terpin pada batch: '.$snapshot['im_number'].' revisi '.$snapshot['revision_no'].'.'
            : 'Batch ini tidak punya IM yang terpin.';

        $outcomes = $batch['im_outcomes'] ?? [];
        $pass = 0;
        foreach ($outcomes as $o) {
            if ($o['outcome'] === 'PASS') {
                $pass++;

                continue;
            }
            $decision = $o['confirmed_decision'] ? ', keputusan QC tercatat: '.$o['confirmed_decision'] : '';
            $out[] = 'Aturan IM '.$o['rule_key'].': '.$o['outcome'].$decision.'.';
        }
        if ($pass > 0) {
            $out[] = $pass.' aturan IM lain pada batch ini PASS.';
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $batches
     * @return list<string>
     */
    private function historyFacts(array $batches, ValidationFeedbackLoop $loop): array
    {
        $others = array_values(array_filter($batches, fn ($b) => (string) $b['no_batch'] !== (string) $loop->ipc_batch_no));
        if ($others === []) {
            return [];
        }

        $fail = $review = 0;
        foreach ($others as $b) {
            $set = array_column($b['im_outcomes'] ?? [], 'outcome');
            $fail += in_array('FAIL', $set, true) ? 1 : 0;
            $review += in_array('REVIEW', $set, true) ? 1 : 0;
        }

        return ['Riwayat FG ini: '.count($others).' batch IPC lain, '.$fail.' dengan outcome FAIL dan '.$review.' dengan outcome REVIEW.'];
    }

    /**
     * @return list<string>
     */
    private function loopFacts(ValidationFeedbackLoop $loop): array
    {
        $steps = $loop->steps->keyBy('step');
        $done = $skipped = $pending = [];
        foreach (ValidationFeedbackLoop::STEPS as $step) {
            $state = $steps->get($step)?->state;
            if ($state === 'done') {
                $done[] = $step;
            } elseif ($state === 'skipped') {
                $skipped[] = $step;
            } else {
                $pending[] = $step;
            }
        }

        $out = [];
        if ($done !== []) {
            $out[] = 'Langkah loop yang sudah selesai: '.implode(', ', $done).'.';
        }
        if ($skipped !== []) {
            $out[] = 'Langkah loop yang dilewati: '.implode(', ', $skipped).'.';
        }
        $out[] = $pending === [] ? 'Semua langkah loop sudah terisi.' : 'Langkah loop yang belum diisi: '.implode(', ', $pending).'.';

        return $out;
    }
}
