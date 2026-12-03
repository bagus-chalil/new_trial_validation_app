<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Validation\QualityOverview;
use Illuminate\Support\Facades\Cache;

/**
 * "Pantauan AI" on the Quality Overview. Consumer only: the rule-based facts of QualityOverview go to
 * the Vision Service (kind `quality_overview`), which owns the prompt and refuses an answer that
 * recommends approve/reject/hold. The attention list stays visible either way; nothing here changes data.
 */
class QualityOverviewAnalyzer
{
    private const CACHE_SECONDS = 900;

    public function __construct(
        private readonly QualityOverview $overview,
        private readonly InsightClient $insights,
    ) {}

    /**
     * @return array{ok: bool, text?: string, error?: string, cached?: bool}
     */
    public function analyze(User $user, string $locale): array
    {
        $facts = $this->overview->facts($this->overview->build($user));
        $key = 'quality-overview-ai:'.sha1($locale."\n".implode("\n", $facts));

        if (($cached = Cache::get($key)) !== null) {
            return ['ok' => true, 'text' => $cached, 'cached' => true];
        }

        $result = $this->insights->summarize(InsightClient::KIND_QUALITY_OVERVIEW, $facts, $locale);

        if (! $result['ok']) {
            return ['ok' => false, 'error' => __('insight.errors.'.$result['code'])];
        }

        Cache::put($key, $result['text'], self::CACHE_SECONDS);

        return ['ok' => true, 'text' => $result['text']];
    }
}
