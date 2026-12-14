<?php

namespace App\Services\Ai;

use App\Models\ImRevision;
use App\Models\Trial;
use App\Models\User;
use App\Support\ImSections;
use Illuminate\Support\Facades\Cache;

/**
 * "Draf saran isi IM (AI)" for one IM revision worksheet. Consumer only: facts about the worksheet
 * (what is filled, what is empty) and the digest of the Approved trials that back it (the same
 * rule-based points as the Report Summary, via TrialSummaryBuilder) go to the Vision Service (kind
 * `im_draft_suggestion`). The text is advice for the QA editor on what the approved trials suggest
 * for the empty parts: it never writes to the worksheet, never approves the IM and sends no people
 * names (the builder already leaves them out; the master's customer/brand are company names).
 */
class ImDraftAnalyzer
{
    public const SUBJECT = 'vd_im_revision';

    private const CACHE_SECONDS = 1800;

    private const MAX_TRIALS = 3;

    private const POINTS_PER_TRIAL = 12;

    private const SECTION_LABEL = [
        'bom' => 'BOM', 'filling_point' => 'titik filling', 'appearance_point' => 'titik appearance', 'weight' => 'berat',
        'coding' => 'coding', 'packing_point' => 'titik packing', 'surveillance_initial' => 'surveillance awal', 'surveillance_periodic' => 'surveillance berkala',
    ];

    public function __construct(
        private readonly InsightClient $insights,
        private readonly TrialSummaryBuilder $builder,
        private readonly DraftFeedbackLogger $feedback,
    ) {}

    /**
     * @return array{ok: bool, text?: string, error?: string, cached?: bool, draft_id?: int, none?: bool}
     */
    public function analyze(ImRevision $revision, string $locale, ?User $user = null): array
    {
        $trials = $this->trials($revision);

        if ($trials === []) {
            return ['ok' => true, 'none' => true, 'text' => __('im_master.ai.none')];
        }

        $facts = $this->facts($revision, $trials);
        $key = 'im-draft-ai:'.sha1($locale."\n".implode("\n", $facts));

        if (($cached = Cache::get($key)) !== null) {
            return ['ok' => true, 'text' => $cached, 'cached' => true] + $this->log($user, $revision, $locale, $facts, $cached);
        }

        $result = $this->insights->summarize(InsightClient::KIND_IM_DRAFT_SUGGESTION, $facts, $locale);

        if (! $result['ok']) {
            return ['ok' => false, 'error' => __('insight.errors.'.$result['code'])];
        }

        Cache::put($key, $result['text'], self::CACHE_SECONDS);

        return ['ok' => true, 'text' => $result['text']] + $this->log($user, $revision, $locale, $facts, $result['text']);
    }

    /**
     * @param  list<string>  $facts
     * @return array{draft_id?: int}
     */
    private function log(?User $user, ImRevision $revision, string $locale, array $facts, string $text): array
    {
        if ($user === null) {
            return [];
        }

        try {
            $row = $this->feedback->recordDraft($user, InsightClient::KIND_IM_DRAFT_SUGGESTION, self::SUBJECT, (int) $revision->id, $locale, $facts, $text);

            return ['draft_id' => $row->id];
        } catch (\Throwable) {
            // Logging the draft must never break showing it (e.g. the table is not migrated yet).
            return [];
        }
    }

    /**
     * Approved trials that back this IM: the ones already attached as evidence first, otherwise the
     * latest Approved trials of the same product. Only Approved, not deleted trials ever count.
     *
     * @return list<Trial>
     */
    public function trials(ImRevision $revision): array
    {
        $master = $revision->master;
        $ids = $revision->evidence()->where('kind', 'trial')->whereNotNull('trial_id')->pluck('trial_id')->all();

        $query = Trial::query()->whereNull('deleted_at')->where('progress_status', 'Approved');
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        } elseif ($master !== null) {
            $query->where(function ($q) use ($master) {
                $q->where('product_id', $master->product_id);
                if ($master->product_name !== '') {
                    $q->orWhere('product_name', $master->product_name);
                }
            });
        } else {
            return [];
        }

        return array_values($query->orderByDesc('id')->limit(self::MAX_TRIALS)->get()->all());
    }

    /**
     * @param  list<Trial>  $trials
     * @return list<string>
     */
    public function facts(ImRevision $revision, array $trials): array
    {
        $master = $revision->master;
        $facts = [];

        $facts[] = 'IM '.$revision->im_number.' revisi '.$revision->revision_no.', status '.$revision->status
            .($master !== null ? ', FG '.$master->fg_code.', '.trim((string) $master->product_name) : '').'.';
        if (trim((string) $revision->revision_reason) !== '') {
            $facts[] = 'Alasan revisi: '.mb_substr(trim((string) $revision->revision_reason), 0, 200);
        }

        $counts = $revision->parameters()->selectRaw('section, count(*) as c')->groupBy('section')->pluck('c', 'section')->all();
        $filled = $empty = [];
        foreach (ImSections::keys() as $section) {
            $label = self::SECTION_LABEL[$section] ?? $section;
            if (($counts[$section] ?? 0) > 0) {
                $filled[] = $label.' ('.$counts[$section].' baris)';
            } else {
                $empty[] = $label;
            }
        }
        $facts[] = $filled === [] ? 'Worksheet IM belum punya parameter terstruktur.' : 'Bagian worksheet yang sudah terisi: '.implode(', ', $filled).'.';
        if ($empty !== []) {
            $facts[] = 'Bagian worksheet yang masih kosong: '.implode(', ', $empty).'.';
        }

        $content = (array) ($revision->content ?? []);
        $blank = array_values(array_filter(ImSections::contentKeys(), fn ($k) => trim((string) ($content[$k] ?? '')) === ''));
        if ($blank !== []) {
            $facts[] = 'Blok isian bebas yang masih kosong: '.implode(', ', $blank).'.';
        }

        foreach ($trials as $trial) {
            $facts[] = 'Trial Approved '.$trial->trial_code.' dipakai sebagai bukti:';
            $points = array_slice(array_column($this->builder->build($trial), 'text'), 0, self::POINTS_PER_TRIAL);
            foreach ($points as $point) {
                $facts[] = '  '.$point;
            }
        }

        return $facts;
    }
}
