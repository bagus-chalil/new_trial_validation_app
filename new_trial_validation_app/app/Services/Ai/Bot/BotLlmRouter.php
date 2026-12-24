<?php

namespace App\Services\Ai\Bot;

use App\Models\User;
use App\Services\Ai\InsightClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Second layer for questions the rule-based IntentRecognizer could not place. The Vision Service
 * (Ollama) only CLASSIFIES: it picks one intent from the closed catalog below plus parameters, as
 * JSON. This class validates that pick again (the model is never trusted) and returns a plain
 * intent + params for the normal read-only TrialBotTools path, or null for "stay unknown".
 *
 * Never sends people's emails (masked), never writes data, and is a no-op when Vision insights
 * are off, throttled, busy or unreachable.
 */
class BotLlmRouter
{
    /** Closed catalog: intent => [description for the model, params it may fill, params that are required]. */
    private const CATALOG = [
        IntentRecognizer::INTENT_MY_QUEUE => ['Pekerjaan yang menunggu saya (review/approval/revisi)', [], []],
        IntentRecognizer::INTENT_TRIALS_BY_STATUS => ['Daftar atau jumlah trial menurut status dan/atau jenis produk', ['status', 'product_type'], []],
        IntentRecognizer::INTENT_LATEST_TRIALS => ['Trial terbaru, boleh dengan status/jenis produk dan jumlah', ['status', 'product_type', 'limit'], []],
        IntentRecognizer::INTENT_SUMMARY => ['Ringkasan angka seluruh trial yang boleh dilihat pengguna', [], []],
        IntentRecognizer::INTENT_MY_TRIALS => ['Trial yang dibuat oleh pengguna sendiri', ['status', 'product_type'], []],
        IntentRecognizer::INTENT_SEARCH_TRIALS => ['Cari trial menurut kata kunci (nama produk, kode)', ['keyword'], ['keyword']],
        IntentRecognizer::INTENT_TRIAL_STATUS => ['Status satu trial tertentu menurut kodenya', ['trial_code'], ['trial_code']],
        IntentRecognizer::INTENT_TRIAL_NOT_OK => ['Kenapa satu trial tertentu punya parameter NOT OK', ['trial_code'], ['trial_code']],
        IntentRecognizer::INTENT_TRIAL_REVIEWS => ['Departemen mana yang sudah atau belum mereview satu trial tertentu', ['trial_code'], ['trial_code']],
        IntentRecognizer::INTENT_STEP_DURATION => ['Berapa lama biasanya satu tahap proses (persiapan, review, approval)', ['stage', 'department', 'product_type'], []],
        IntentRecognizer::INTENT_STUCK_TRIALS => ['Trial yang terlalu lama tidak bergerak', ['days'], []],
        IntentRecognizer::INTENT_NOT_OK_HOTSPOTS => ['Parameter yang paling sering NOT OK', ['product_type'], []],
        IntentRecognizer::INTENT_QUALITY_OVERVIEW => ['Ringkasan kondisi siklus mutu produk (PIE, Trial, IM, IPC) dan hal yang perlu perhatian', [], []],
        IntentRecognizer::INTENT_IPC_WITHOUT_IM => ['FG mana yang IPC-nya sedang berjalan padahal belum ada IM efektif', [], []],
        IntentRecognizer::INTENT_PROCESS_WATCH => ['Trial yang menunggu review atau approval lebih lama dari biasanya (melewati batas lambat yang dipelajari)', [], []],
        IntentRecognizer::INTENT_FG_READINESS => ['Kesiapan satu FG (kode numerik): status PIE, Trial, IM, dan IPC', ['fg_code'], ['fg_code']],
        IntentRecognizer::INTENT_IM_NOT_EFFECTIVE => ['Daftar FG yang IM-nya sudah dibuat tetapi belum efektif (Draft, In Review, atau Terjadwal); khusus tim QA', [], []],
        IntentRecognizer::INTENT_JOURNEY_STATUS => ['Posisi satu Product Journey menurut nomornya (PJ-NPD-2612-001): status case, Risk Assessment, trial, IM, IPC', ['journey_no'], ['journey_no']],
        IntentRecognizer::INTENT_DATA_QUERY => ['Pertanyaan data lain: jumlah, daftar, peringkat, perbandingan, atau tren (per periode, customer, mesin, risiko, departemen) tentang trial, mixing, assessment, tooling, improvement, project, atau batch IPC. Bukan jumlah data master', [], []],
        IntentRecognizer::INTENT_TABLE_SEARCH => ['Isi, detail, atau jumlah data terdaftar (berapa customer, brand, FG, mesin), juga trial menurut alasan atau catatannya: master FG, bulk, PM, supplier, bahan baku, customer, brand, mesin, line, spesifikasi, IM, QCO, plan, PO, vendor, tahap project, alat tooling, catatan, komentar', [], []],
        IntentRecognizer::INTENT_HOW_TO => ['Pertanyaan tentang memakai aplikasi: cara, langkah, letak menu, arti istilah atau status, siapa yang berwenang, kenapa sesuatu tidak bisa dilakukan', [], []],
        IntentRecognizer::INTENT_WEIGHING_NORM => ['Norma/sebaran berat timbang untuk jenis produk dan bagian (Packaging/Filling)', ['product_type', 'section'], ['product_type', 'section']],
    ];

    private const STATUSES = ['Draft', 'In Review', 'Ready for Approval', 'Approved', 'Need Revision', 'Rejected'];

    private const SECTIONS = ['Packaging', 'Filling'];

    private const STAGES = ['prepare', 'review', 'approval'];

    private const DEPARTMENTS = ['PROD', 'RNI', 'QAC', 'PRNI', 'PIE', 'PI'];

    public function __construct(private readonly InsightClient $insights) {}

    public function enabled(): bool
    {
        return (bool) config('ai.insights.enabled') && (bool) config('ai.bot_route.enabled');
    }

    /**
     * @param  list<string>  $productTypes
     * @param  list<array<string, mixed>>  $examples  remembered wordings, see BotMemory::examples()
     * @return array{intent: string, params: array<string, mixed>}|null
     */
    public function route(User $user, string $question, array $productTypes, array $examples = []): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $question = self::mask($question);
        $cacheKey = 'bot-route:'.sha1(mb_strtolower($question)."\n".implode('|', $productTypes));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return is_string($cached['intent'] ?? null) ? ['intent' => $cached['intent'], 'params' => (array) ($cached['params'] ?? [])] : null;
        }

        $limiterKey = 'bot-route:user:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, (int) config('ai.bot_route.per_minute'))) {
            return null;
        }
        RateLimiter::hit($limiterKey, 60);

        // The Ollama server is serial: wait briefly for a running request, then give up quietly.
        $lock = Cache::lock('vision-ollama-bot-route', (int) config('ai.bot_route.timeout') + 10);
        try {
            $lock->block((int) config('ai.bot_route.lock_wait_seconds'));
        } catch (LockTimeoutException) {
            return null;
        }

        try {
            $result = $this->insights->route($question, $this->catalog(), $productTypes, (int) config('ai.bot_route.timeout'), $examples);
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return null;
        }

        $validated = $this->validate($result['intent'], $result['params'], $result['confidence'], $productTypes);

        // Cache hits and clean misses alike (a miss for a shorter time) so a repeated question costs nothing.
        Cache::put($cacheKey, $validated ?? ['intent' => null], $validated === null ? 600 : (int) config('ai.bot_route.cache_seconds'));

        return $validated;
    }

    /**
     * The model's pick is re-checked here: known intent, confident enough, params typed and inside their
     * allow-lists, required params present. Anything else is a miss.
     *
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $productTypes
     * @return array{intent: string, params: array<string, mixed>}|null
     */
    public function validate(?string $intent, array $params, float $confidence, array $productTypes): ?array
    {
        if ($intent === null || ! isset(self::CATALOG[$intent]) || $confidence < (float) config('ai.bot_route.min_confidence')) {
            return null;
        }

        [, $allowed, $required] = self::CATALOG[$intent];
        $clean = [];

        foreach ($allowed as $key) {
            $value = $params[$key] ?? null;
            $value = match ($key) {
                'status' => $this->oneOf($value, self::STATUSES),
                'section' => $this->oneOf($value, self::SECTIONS),
                'stage' => $this->oneOf($value, self::STAGES),
                'department' => $this->oneOf($value, self::DEPARTMENTS),
                'product_type' => $this->oneOf($value, $productTypes),
                'limit' => is_numeric($value) ? min(10, max(1, (int) $value)) : null,
                'days' => is_numeric($value) ? min(365, max(1, (int) $value)) : null,
                'fg_code' => is_string($value) && preg_match('/^\d{6,12}$/', trim($value)) === 1 ? trim($value) : null,
                'journey_no' => is_string($value) && preg_match('/^(?:PJ|VAL)-(?:NPD|IMP|MIX)-\d{4}-\d{1,4}$/i', trim($value)) === 1 ? strtoupper(trim($value)) : null,
                'trial_code' => is_string($value) && preg_match('/^TRIAL-\d{8}-\d{6}(?:-[A-Z0-9]+)?$/i', trim($value)) === 1 ? strtoupper(trim($value)) : null,
                default => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 80) : null, // keyword
            };

            if ($value !== null) {
                $clean[$key] = $value;
            }
        }

        foreach ($required as $key) {
            if (! isset($clean[$key])) {
                return null;
            }
        }

        return ['intent' => $intent, 'params' => $clean];
    }

    /** @return list<array{name: string, description: string, params: list<string>}> */
    public function catalog(): array
    {
        $out = [];
        foreach (self::CATALOG as $name => [$description, $params]) {
            $out[] = ['name' => $name, 'description' => $description, 'params' => $params];
        }

        return $out;
    }

    /** @return list<string> */
    public function intents(): array
    {
        return array_keys(self::CATALOG);
    }

    /** Emails never leave the app (names in free text cannot be detected reliably; the service is internal). */
    public static function mask(string $question): string
    {
        return trim(preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[email]', $question) ?? $question);
    }

    /** @param  array<int, string>  $allowed */
    private function oneOf(mixed $value, array $allowed): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        foreach ($allowed as $candidate) {
            if (mb_strtolower($candidate) === mb_strtolower(trim($value))) {
                return $candidate;
            }
        }

        return null;
    }
}
