<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Validation\RiskAssessmentAgenda;
use Illuminate\Support\Facades\Cache;

/**
 * "Ringkasan agenda (AI)" for the weekly Meeting Mode. Consumer only: the agenda is read from
 * RiskAssessmentAgenda, turned into plain facts here, and the Vision Service (kind
 * `meeting_agenda_summary`) words them. The text is a reading aid only: it never confirms a risk,
 * never picks a Journey to approve and writes nothing. No person names are sent (only Journey
 * numbers, product names, departments and ratings).
 */
class MeetingAgendaAnalyzer
{
    public const SUBJECT = 'vd_meeting_agenda';

    private const CACHE_SECONDS = 900;

    private const MAX_ITEMS = 12;

    private const DEPT = ['prni' => 'PRNI', 'rni_formulator' => 'RNI-Formulator', 'rni_ct' => 'RNI-CT', 'pie' => 'PIE'];

    private const REASON = ['high' => 'ada risiko High', 'not_compatible' => 'CT tidak compatible', 'differ' => 'penilaian antar departemen berbeda'];

    public function __construct(
        private readonly InsightClient $insights,
        private readonly DraftFeedbackLogger $feedback,
    ) {}

    /**
     * @return array{ok: bool, text?: string, error?: string, cached?: bool, draft_id?: int, none?: bool}
     */
    public function analyze(User $user, string $locale): array
    {
        $agenda = RiskAssessmentAgenda::build($user);

        if ($agenda['meeting'] === [] && $agenda['direct'] === []) {
            return ['ok' => true, 'none' => true, 'text' => __('risk.meeting.ai.none')];
        }

        $facts = $this->facts($agenda);
        $key = 'meeting-agenda-ai:'.sha1($locale."\n".implode("\n", $facts));

        if (($cached = Cache::get($key)) !== null) {
            return ['ok' => true, 'text' => $cached, 'cached' => true] + $this->log($user, $locale, $facts, $cached);
        }

        $result = $this->insights->summarize(InsightClient::KIND_MEETING_AGENDA_SUMMARY, $facts, $locale);

        if (! $result['ok']) {
            return ['ok' => false, 'error' => __('insight.errors.'.$result['code'])];
        }

        Cache::put($key, $result['text'], self::CACHE_SECONDS);

        return ['ok' => true, 'text' => $result['text']] + $this->log($user, $locale, $facts, $result['text']);
    }

    /**
     * @param  list<string>  $facts
     * @return array{draft_id?: int}
     */
    private function log(User $user, string $locale, array $facts, string $text): array
    {
        try {
            $row = $this->feedback->recordDraft($user, InsightClient::KIND_MEETING_AGENDA_SUMMARY, self::SUBJECT, null, $locale, $facts, $text);

            return ['draft_id' => $row->id];
        } catch (\Throwable) {
            // Logging the draft must never break showing it (e.g. the table is not migrated yet).
            return [];
        }
    }

    /**
     * @param  array{meeting: list<array<string, mixed>>, direct: list<array<string, mixed>>, waiting_ct: list<array<string, mixed>>, incomplete: list<array<string, mixed>>}  $agenda
     * @return list<string>
     */
    public function facts(array $agenda): array
    {
        $facts = [sprintf(
            'Agenda minggu ini: %d Journey perlu dibahas di meeting, %d bisa dikonfirmasi langsung, %d menunggu CT, %d menunggu departemen lain.',
            count($agenda['meeting']), count($agenda['direct']), count($agenda['waiting_ct']), count($agenda['incomplete']),
        )];

        foreach (array_slice($agenda['meeting'], 0, self::MAX_ITEMS) as $item) {
            $facts[] = $this->itemFact($item);
        }
        if (count($agenda['meeting']) > self::MAX_ITEMS) {
            $facts[] = (count($agenda['meeting']) - self::MAX_ITEMS).' Journey lain yang perlu dibahas tidak diuraikan.';
        }

        if ($agenda['direct'] !== []) {
            $nos = array_map(fn ($i) => (string) $i['journey_no'], array_slice($agenda['direct'], 0, self::MAX_ITEMS));
            $facts[] = 'Bisa dikonfirmasi langsung (tidak perlu dibahas): '.implode(', ', $nos).'.';
        }

        return $facts;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemFact(array $item): string
    {
        $reasons = array_map(fn ($r) => self::REASON[$r] ?? $r, $item['reasons']);
        $parts = [];
        foreach ($item['cards'] as $card) {
            $label = self::DEPT[$card['dept']] ?? $card['dept'];
            $parts[] = $label.': '.($card['risk'] ?? 'belum diisi');
            if ($card['ct_conclusion'] !== null && $card['ct_conclusion'] !== '') {
                $parts[] = 'kesimpulan CT '.$card['ct_conclusion'];
            }
        }

        $line = 'Journey '.$item['journey_no'].' ('.trim((string) $item['product_name']).'), alasan dibahas: '
            .($reasons === [] ? 'tidak tercatat' : implode(', ', $reasons)).'. Penilaian: '.implode('; ', $parts).'.';
        if ($item['suggested_risk'] !== null) {
            $line .= ' Risiko tertinggi dari departemen: '.$item['suggested_risk'].'.';
        }

        return $line;
    }
}
