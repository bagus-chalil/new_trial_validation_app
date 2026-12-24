<?php

namespace App\Services\Ai\Bot;

/**
 * Rule-based question recognizer for the trial bot: keywords and aliases in
 * Indonesian / English / Korean, no model, no network. Pure — it only turns
 * text into an intent + params; the TrialBotTools fetch the data and the
 * answer templates build the sentence. Product types are injected (they live
 * in master_options) so this class stays testable without a database.
 *
 * Anything it cannot place returns INTENT_UNKNOWN, which the caller logs as
 * an unmatched question (the intent backlog) and answers with suggestions.
 */
class IntentRecognizer
{
    public const INTENT_MY_QUEUE = 'my_queue';

    public const INTENT_TRIALS_BY_STATUS = 'trials_by_status';

    public const INTENT_TRIAL_STATUS = 'trial_status';

    public const INTENT_STUCK_TRIALS = 'stuck_trials';

    public const INTENT_NOT_OK_HOTSPOTS = 'not_ok_hotspots';

    public const INTENT_WEIGHING_NORM = 'weighing_norm';

    public const INTENT_HELP = 'help';

    public const INTENT_SUMMARY = 'summary';

    public const INTENT_MY_TRIALS = 'my_trials';

    public const INTENT_LATEST_TRIALS = 'latest_trials';

    public const INTENT_STEP_DURATION = 'step_duration';

    public const INTENT_HOW_TO = 'how_to';

    /** Never recognized here: set by BotController when a sentence asks to fill in a form (BotFormEngine). */
    public const INTENT_START_FORM = 'start_form';

    public const INTENT_SEARCH_TRIALS = 'search_trials';

    public const INTENT_TRIAL_NOT_OK = 'trial_not_ok';

    public const INTENT_TRIAL_REVIEWS = 'trial_reviews';

    public const INTENT_QUALITY_OVERVIEW = 'quality_overview';

    public const INTENT_FG_READINESS = 'fg_readiness';

    public const INTENT_IPC_WITHOUT_IM = 'ipc_without_im';

    public const INTENT_PROCESS_WATCH = 'process_watch';

    public const INTENT_IM_NOT_EFFECTIVE = 'im_not_effective';

    public const INTENT_JOURNEY_STATUS = 'journey_status';

    /** Greetings, "test", thanks, goodbyes: answered instantly by rules, never sent to the LLM router. */
    public const INTENT_SMALLTALK = 'smalltalk';

    /** Free data question answered through a validated query plan (Data\DataQueryRunner); never picked by the rules. */
    public const INTENT_DATA_QUERY = 'data_query';

    /** Question about the content of a table, answered from the rows found there (Data\TableScanner); never picked by the rules. */
    public const INTENT_TABLE_SEARCH = 'table_search';

    public const INTENT_UNKNOWN = 'unknown';

    /**
     * Whole-message phrases only (after punctuation is stripped), so a real question that merely starts
     * with "halo" still goes through the normal intents.
     */
    private const SMALLTALK = [
        'greeting' => [
            'halo', 'hallo', 'hai', 'hay', 'hi', 'hello', 'hey', 'hei', 'pagi', 'siang', 'sore', 'malam', 'selamat pagi', 'selamat siang', 'selamat sore',
            'selamat malam', 'assalamualaikum', 'assalamu alaikum', 'good morning', 'good afternoon', 'good evening',
            '안녕', '안녕하세요', '하이',
        ],
        'test' => ['test', 'tes', 'testing', 'tesing', 'coba', 'cek', 'ping', 'p', '테스트', '시험'],
        'thanks' => ['terima kasih', 'makasih', 'thanks', 'thank you', 'thx', 'terimakasih', 'trims', 'oke makasih', 'ok makasih', 'oke terima kasih', 'ok terima kasih', 'ok thanks', 'okay thanks', '감사합니다', '감사', '고마워요', '고맙습니다'],
        'bye' => ['dadah', 'bye', 'sampai jumpa', 'sampai nanti', 'see you', 'goodbye', '안녕히 계세요', '안녕히 가세요'],
        'ack' => ['ok', 'oke', 'okay', 'baik', 'siap', 'sip', 'sipp', 'mantap', 'sip sip', '알겠습니다', '네', '좋아요'],
    ];

    /** Words that may follow a smalltalk phrase without changing its meaning ("halo bot"). */
    private const SMALLTALK_ADDRESS = ['bot', 'asisten', 'assistant', 'kak', 'min', 'admin', 'sayang', 'dong', 'ya', 'nih', 'banyak', 'ya bot'];

    private const HELP_WORDS = [
        'kamu bisa apa', 'bisa apa', 'bisa bantu', 'bisa ngapain', 'fitur kamu', 'kamu bisa aa', 'bisa kamu lakukan', 'kamu bisa lakukan', 'bisa kamu bantu', 'bantuan', 'bantu saya', 'apa saja yang bisa', 'help', 'what can you do', 'what do you do',
        '도움말', '뭘 할 수', '무엇을 할 수',
    ];

    /** Longest / most specific aliases first: "need revision" before "revision", "ready for approval" before "approved". */
    private const STATUS_ALIASES = [
        'Ready for Approval' => ['ready for approval', 'siap approval', 'siap diapprove', 'menunggu approval', 'waiting for approval',
            'butuh approval', 'perlu approval', 'menunggu persetujuan', 'butuh persetujuan', 'perlu persetujuan',
            'belum diapprove', 'belum di approve', 'belum di-approve', 'belum approve', 'belum approved', 'belum disetujui', 'not approved yet', 'needs approval', '승인 대기', '승인대기'],
        'Need Revision' => ['need revision', 'perlu revisi', 'butuh revisi', 'revisi', 'revision', '수정 필요', '수정필요'],
        'In Review' => ['in review', 'sedang direview', 'sedang di review', 'sedang di-review', 'sedang review', 'dalam review',
            'belum direview', 'belum di review', 'belum di-review', 'menunggu review', 'butuh review', 'perlu direview', '검토 중', '검토중'],
        'Approved' => ['approved', 'disetujui', 'diapprove', 'di approve', 'di-approve', 'sudah approve', 'sudah selesai', '승인됨', '승인 완료'],
        'Rejected' => ['rejected', 'ditolak', 'direject', 'di reject', 'di-reject', 'trial gagal', 'trial yang gagal', '반려', '거절'],
        'Draft' => ['draft', 'draf', '초안'],
    ];

    private const QUALITY_OVERVIEW_WORDS = [
        'siklus mutu', 'kondisi mutu', 'quality overview', 'quality cycle', 'quality status', 'overview mutu', 'pantauan mutu',
        '품질 개요', '품질 사이클', '품질 현황',
    ];

    private const READINESS_WORDS = [
        'kesiapan', 'siap atau belum', 'readiness', 'ready status', 'how ready', 'is ready',
        '준비 상태', '준비도', '준비 현황',
    ];

    /** "Where is it now" phrasings; only count together with an FG code or a Journey number. */
    private const PROGRESS_WORDS = [
        'sampai mana', 'sudah sampai', 'sudah di mana', 'sedang di mana', 'posisinya', 'progresnya', 'progres', 'progress', 'how far', 'where is', 'where are we',
        '어디까지', '진행 상황', '진행상황',
    ];

    private const IM_NOT_EFFECTIVE_WORDS = [
        'belum efektif', 'belum berlaku', 'belum effective', 'belum terbit', 'not effective', 'not yet effective', 'isn\'t effective', 'not in effect',
        '유효하지 않', '미발효', '아직 유효',
    ];

    /** A Product Journey number (PJ-NPD-2612-001) or an old case number (VAL-NPD-2611-001). */
    private const JOURNEY_NO_PATTERN = '/(?<![\p{L}\p{N}-])((?:PJ|VAL)-(?:NPD|IMP|MIX)-\d{4}-\d{1,4})(?![\p{L}\p{N}])/iu';

    private const PROCESS_WATCH_WORDS = [
        'lebih lama dari biasanya', 'lebih lama dari normal', 'lebih lambat dari biasanya', 'melewati batas lambat', 'pemantau proses', 'pantau proses',
        'process watch', 'longer than usual', 'longer than normal', 'slower than usual', 'slower than normal', 'past the slow threshold',
        '평소보다 오래', '평소보다 느린', '평소보다 늦',
    ];

    private const IPC_WORDS = ['ipc'];

    private const WITHOUT_IM_WORDS = [
        'tanpa im', 'belum ada im', 'belum punya im', 'tanpa instruksi mutu', 'im efektif', 'without im', 'without an effective im', 'without effective im', 'no effective im', 'no im',
        'im 없', 'im이 없', 'im 미',
    ];

    /** A finish-good code is purely numeric (6 to 12 digits), e.g. 605705010. */
    private const FG_CODE_PATTERN = '/(?<![\p{L}\p{N}-])(\d{6,12})(?![\p{L}\p{N}])/u';

    private const MY_QUEUE_WORDS = [
        'tugas saya', 'tugasku', 'pekerjaan saya', 'antrian saya', 'antrean saya', 'yang harus saya', 'apa yang harus', 'harus saya kerjakan', 'pending saya',
        'harus ngapain', 'ada tugas', 'tugas apa', 'tugas hari ini', 'pekerjaan hari ini', 'to do', 'to-do',
        'my queue', 'my tasks', 'my work', 'todo', 'what should i do', 'waiting for me',
        '내 작업', '내 할 일', '할 일', '내 대기',
    ];

    /** "Apa yang menunggu saya", "ada yang perlu saya review?": work addressed to the asker (after EverydayWords). */
    private const MY_TURN_PATTERN = '/(?<![\p{L}\p{N}])(?:(?:menunggu|pending|tertahan|nyangkut)\s+(?:di\s+|sama\s+|ke\s+)?saya|(?:perlu|harus|belum|menunggu)\s+saya\s+(?:review|approve|setujui|kerjakan|revisi|perbaiki|lanjutkan|isi|selesaikan))(?![\p{L}\p{N}])/u';

    /** "Kasih tahu saya ...", "saya mau lihat ...": the asker is only the listener here, not the owner. */
    private const LISTENER_PATTERN = '/(?<![\p{L}\p{N}])(?:(?:kasih|beri|bantu|tunjukkan|tampilkan|carikan)(?:\s+(?:tahu|tau|lihat))?(?:\s+ke)?\s+saya|saya\s+(?:mau|ingin|pengen|pingin|butuh|perlu|cari))(?![\p{L}\p{N}])/u';

    private const STUCK_WORDS = [
        'stuck', 'macet', 'tertahan', 'nyangkut', 'mengendap', 'telat', 'terlambat', 'lama banget', 'lama sekali', 'tidak gerak', 'lama tidak', 'tidak bergerak', 'terlalu lama', 'mandek', 'overdue', 'lama menunggu', 'long time',
        '지연', '오래', '정체',
    ];

    private const NOT_OK_WORDS = [
        'not ok', 'notok', 'sering gagal', 'paling sering gagal', 'sering tidak ok', 'hotspot', 'fail the most', 'fails most', 'most failing', 'often fail',
        '부적합', '자주 실패', '불합격',
    ];

    private const WEIGHING_WORDS = [
        'timbang', 'berat', 'weighing', 'weight', 'spread', 'sebaran',
        '칭량', '무게', '중량',
    ];

    private const SECTION_ALIASES = [
        'Packaging' => ['packaging', 'kemasan', '포장'],
        'Filling' => ['filling', 'pengisian', '충전'],
    ];

    private const LIST_WORDS = [
        'berapa', 'jumlah', 'daftar', 'list', 'tampilkan', 'lihat', 'show', 'how many', 'count', 'trial apa', 'which trial',
        '몇', '목록', '보여',
    ];

    private const SUMMARY_WORDS = [
        'masih jalan', 'masih berjalan', 'sedang berjalan', 'kondisi trial sekarang', 'kondisi trial saat ini', 'kondisi semua trial',
        'ringkasan', 'rekap', 'gambaran', 'statistik', 'secara keseluruhan', 'total trial', 'jumlah total', 'summary', 'overview', 'statistics', 'overall', 'in total',
        '요약', '통계', '현황', '전체 트라이얼',
    ];

    private const LATEST_WORDS = [
        'terbaru', 'paling baru', 'trial terakhir', 'terakhir dibuat', 'baru dibuat', 'baru-baru', 'latest', 'newest', 'recent', 'recently',
        '최신', '최근',
    ];

    /** Words that turn a "status of TRIAL-..." question into "why NOT OK" (checked with the trial code removed). */
    private const TRIAL_NOT_OK_WORDS = [
        'not ok', 'notok', 'tidak ok', 'gagal', 'kenapa', 'mengapa', 'why', 'fail', 'bermasalah',
        '부적합', '실패', '왜',
    ];

    /** Words that turn it into "who reviewed / who has not reviewed yet". */
    private const TRIAL_REVIEW_WORDS = [
        'siapa', 'belum review', 'sudah review', 'reviewer', 'status review', 'review dari', 'review department', 'pending review', 'review status', 'who ', 'reviewed by',
        '검토자', '리뷰어', '누가', '검토 현황',
    ];

    private const STEP_DURATION_WORDS = [
        'berapa lama', 'biasanya berapa hari', 'berapa hari biasanya', 'durasi', 'lama proses', 'lamanya', 'rata-rata waktu', 'how long', 'duration', 'turnaround', 'average time', 'typical time',
        '얼마나 걸', '소요 시간', '소요시간',
    ];

    /**
     * Unambiguous "how do I" openers; weaker ones only count together with a
     * topic word. Latin entries start with a space and are matched against the
     * text with a leading space, so "secara keseluruhan" never counts as "cara".
     */
    private const HOW_TO_STRONG_WORDS = [
        ' cara', ' how to', ' how do i', ' how can i', ' how should i', ' langkah', ' tutorial',
        '방법', '어떻게',
    ];

    private const HOW_TO_WEAK_WORDS = [' bagaimana', ' gimana', ' how '];

    /** Topic => keywords, most specific first. */
    private const HOW_TO_TOPICS = [
        'submit_review' => ['submit', 'kirim review', 'ajukan review', 'mengajukan', 'send for review', '제출'],
        'do_review' => ['mereview', 'melakukan review', 'memberi review', 'do a review', 'do review', 'review a trial', 'give a review', '리뷰 작성', '검토 작성', '검토하는', '리뷰하는'],
        'approve' => ['approve', 'approval', 'menyetujui', 'setujui', 'persetujuan', '승인'],
        'revision' => ['revisi', 'revision', 'perbaiki', 'need revision', '수정'],
        'create_trial' => ['buat trial', 'membuat trial', 'bikin trial', 'trial baru', 'create', 'new trial', 'add a trial', '새 트라이얼', '생성'],
        'validation' => ['validasi', 'validation', '검증'],
        'weighing' => ['timbang', 'weigh', '칭량'],
        'attachments' => ['lampiran', 'foto', 'attach', 'upload', 'unggah', '첨부', '사진'],
    ];

    /** Reviewer teams that may be named in a duration question. */
    private const DEPARTMENT_PATTERN = '/(?<![\p{L}\p{N}])(prod|prd|rni|qac|prni|pie|pi)(?![\p{L}\p{N}])/u';

    private const TRIAL_WORDS = ['trial', '트라이얼'];

    /** Standalone words that mean "mine"; Korean has no word boundaries so those are plain substrings. */
    private const OWN_PATTERN = '/(?<![\p{L}\p{N}])(?:saya|aku|milikku|my|mine|i created|i made)(?![\p{L}\p{N}])|내 |내가|제 |나의/u';

    private const SEARCH_VERBS_PATTERN = '/(?<![\p{L}\p{N}])(?:cari(?:kan)?|search(?: for)?|find)(?![\p{L}\p{N}])\s*(.*)$/u';

    private const SEARCH_KOREAN_PATTERN = '/^(.+?)\s*(?:을|를)?\s*(?:찾아|검색)/u';

    /** Filler tokens trimmed from both ends of a search keyword. */
    private const SEARCH_FILLER = [
        'trial', 'trials', 'dengan', 'untuk', 'yang', 'nama', 'bernama', 'kode', 'produk', 'product', 'for', 'with', 'named', 'the', 'a', 'me',
        'dong', 'ya', 'please', 'pls', 'tolong', '트라이얼', '제품',
    ];

    /**
     * @param  array<int, string>  $productTypes  known product_type names (master_options)
     * @param  array{phrases?: array<string, array<int, string>>, status?: array<string, array<int, string>>}  $custom  phrases taught from the admin GUI (AiBotAlias::grouped())
     * @return array{intent:string, params:array<string, mixed>}
     */
    public function recognize(string $question, array $productTypes = [], array $custom = []): array
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $question) ?? ''));

        if ($text === '') {
            return $this->result(self::INTENT_UNKNOWN);
        }

        $smalltalk = $this->smalltalkKind($text);
        if ($smalltalk !== null) {
            return $this->result(self::INTENT_SMALLTALK, ['kind' => $smalltalk]);
        }
        $text = EverydayWords::normalize($text);
        // Phrases taught by an admin are kept as typed, so they go through the same spelling.
        foreach (['phrases', 'status'] as $group) {
            $custom[$group] = array_map(fn (array $phrases) => array_map(EverydayWords::normalize(...), $phrases), $custom[$group] ?? []);
        }

        // A concrete trial code beats everything else; the extra words only pick which question about that trial.
        if (preg_match('/TRIAL-\d{8}-\d{6}(?:-[A-Z0-9]+)?/i', $question, $m)) {
            $code = strtoupper($m[0]);
            $rest = trim(str_ireplace($m[0], ' ', $text));

            if ($this->containsAny($rest, self::TRIAL_NOT_OK_WORDS)) {
                return $this->result(self::INTENT_TRIAL_NOT_OK, ['trial_code' => $code]);
            }
            if ($this->containsAny($rest, self::TRIAL_REVIEW_WORDS)) {
                return $this->result(self::INTENT_TRIAL_REVIEWS, ['trial_code' => $code]);
            }

            return $this->result(self::INTENT_TRIAL_STATUS, ['trial_code' => $code]);
        }

        if (preg_match(self::JOURNEY_NO_PATTERN, $question, $j)) {
            return $this->result(self::INTENT_JOURNEY_STATUS, ['journey_no' => strtoupper($j[1])]);
        }

        $productType = $this->matchProductType($text, $productTypes);
        $extra = fn (string $intent): array => $custom['phrases'][$intent] ?? [];

        // Quality cycle questions (Quality Overview / Readiness). They come before help/how-to so that
        // "bagaimana kesiapan FG ..." is not mistaken for a how-to.
        if ($this->containsAny($text, self::IPC_WORDS) && $this->containsAny($text, [...self::WITHOUT_IM_WORDS, ...$extra(self::INTENT_IPC_WITHOUT_IM)])) {
            return $this->result(self::INTENT_IPC_WITHOUT_IM);
        }
        if (preg_match(self::FG_CODE_PATTERN, $text, $fg) && $this->containsAny($text, [...self::READINESS_WORDS, ...self::PROGRESS_WORDS, ...$extra(self::INTENT_FG_READINESS)])) {
            return $this->result(self::INTENT_FG_READINESS, ['fg_code' => $fg[1]]);
        }
        if (preg_match('/(?<![\p{L}\p{N}])ims?(?![a-z0-9])/u', $text) && $this->containsAny($text, [...self::IM_NOT_EFFECTIVE_WORDS, ...$extra(self::INTENT_IM_NOT_EFFECTIVE)])) {
            return $this->result(self::INTENT_IM_NOT_EFFECTIVE);
        }
        if ($this->containsAny($text, [...self::PROCESS_WATCH_WORDS, ...$extra(self::INTENT_PROCESS_WATCH)])) {
            return $this->result(self::INTENT_PROCESS_WATCH);
        }
        if ($this->containsAny($text, [...self::QUALITY_OVERVIEW_WORDS, ...$extra(self::INTENT_QUALITY_OVERVIEW)])) {
            return $this->result(self::INTENT_QUALITY_OVERVIEW);
        }

        if ($this->containsAny($text, [...self::HELP_WORDS, ...$extra(self::INTENT_HELP)])) {
            return $this->result(self::INTENT_HELP);
        }

        $howTo = $this->howTo($text, $extra(self::INTENT_HOW_TO));
        if ($howTo !== null) {
            return $howTo;
        }

        if ($this->containsAny($text, [...self::MY_QUEUE_WORDS, ...$extra(self::INTENT_MY_QUEUE)]) || preg_match(self::MY_TURN_PATTERN, $text)) {
            return $this->result(self::INTENT_MY_QUEUE);
        }

        if ($this->containsAny($text, [...self::STEP_DURATION_WORDS, ...$extra(self::INTENT_STEP_DURATION)])) {
            return $this->result(self::INTENT_STEP_DURATION, $this->durationParams($text, $productType));
        }

        if ($this->containsAny($text, [...self::STUCK_WORDS, ...$extra(self::INTENT_STUCK_TRIALS)])) {
            $params = [];
            if (preg_match('/(\d{1,3})\s*(?:hari|days?|d\b|일)/u', $text, $m)) {
                $params['days'] = max(1, (int) $m[1]);
            }

            return $this->result(self::INTENT_STUCK_TRIALS, $params);
        }

        if ($this->containsAny($text, [...self::NOT_OK_WORDS, ...$extra(self::INTENT_NOT_OK_HOTSPOTS)])) {
            return $this->result(self::INTENT_NOT_OK_HOTSPOTS, ['product_type' => $productType]);
        }

        if ($this->containsAny($text, [...self::WEIGHING_WORDS, ...$extra(self::INTENT_WEIGHING_NORM)])) {
            return $this->result(self::INTENT_WEIGHING_NORM, [
                'product_type' => $productType,
                'section' => $this->matchAliases($text, self::SECTION_ALIASES),
            ]);
        }

        $statusAliases = [];
        foreach (self::STATUS_ALIASES as $canonical => $words) {
            $statusAliases[$canonical] = [...$words, ...($custom['status'][$canonical] ?? [])];
        }

        $status = $this->matchAliases($text, $statusAliases);

        // "my trials ..." needs an own-word AND a trial-word or a status ("draft saya"), so "tugas saya" (my_queue) stays separate.
        $own = preg_match(self::OWN_PATTERN, preg_replace(self::LISTENER_PATTERN, ' ', $text) ?? $text) === 1;
        if (($own && ($status !== null || $this->containsAny($text, self::TRIAL_WORDS))) || $this->containsAny($text, $extra(self::INTENT_MY_TRIALS))) {
            return $this->result(self::INTENT_MY_TRIALS, ['status' => $status, 'product_type' => $productType]);
        }

        if ($this->containsAny($text, [...self::LATEST_WORDS, ...$extra(self::INTENT_LATEST_TRIALS)])) {
            $params = ['status' => $status, 'product_type' => $productType];
            if (preg_match('/(?<![\d-])(\d{1,2})(?!\d)/', $text, $m)) {
                $params['limit'] = min(10, max(1, (int) $m[1]));
            }

            return $this->result(self::INTENT_LATEST_TRIALS, $params);
        }

        if ($status === null && $this->containsAny($text, [...self::SUMMARY_WORDS, ...$extra(self::INTENT_SUMMARY)])) {
            return $this->result(self::INTENT_SUMMARY);
        }

        $keyword = $this->searchKeyword($text);
        if ($keyword !== null && $status === null) {
            return $this->result(self::INTENT_SEARCH_TRIALS, ['keyword' => $keyword]);
        }

        if ($status !== null || $this->containsAny($text, [...self::LIST_WORDS, ...$extra(self::INTENT_TRIALS_BY_STATUS)])) {
            return $this->result(self::INTENT_TRIALS_BY_STATUS, [
                'status' => $status,
                'product_type' => $productType,
            ]);
        }

        return $this->result(self::INTENT_UNKNOWN);
    }

    /**
     * Built-in keyword lists per intent, so a suggester can compare an
     * unanswered question against what each intent already understands.
     *
     * @return array<string, array<int, string>>
     */
    public function keywords(): array
    {
        return [
            self::INTENT_HELP => self::HELP_WORDS,
            self::INTENT_MY_QUEUE => self::MY_QUEUE_WORDS,
            self::INTENT_STUCK_TRIALS => self::STUCK_WORDS,
            self::INTENT_NOT_OK_HOTSPOTS => self::NOT_OK_WORDS,
            self::INTENT_WEIGHING_NORM => self::WEIGHING_WORDS,
            self::INTENT_TRIALS_BY_STATUS => [...self::LIST_WORDS, ...array_merge(...array_values(self::STATUS_ALIASES))],
            self::INTENT_SUMMARY => self::SUMMARY_WORDS,
            self::INTENT_LATEST_TRIALS => self::LATEST_WORDS,
            self::INTENT_SEARCH_TRIALS => ['cari', 'search', 'find', '찾아', '검색'],
            self::INTENT_STEP_DURATION => self::STEP_DURATION_WORDS,
            self::INTENT_HOW_TO => [...self::HOW_TO_STRONG_WORDS, ...self::HOW_TO_WEAK_WORDS],
            self::INTENT_TRIAL_NOT_OK => self::TRIAL_NOT_OK_WORDS,
            self::INTENT_TRIAL_REVIEWS => self::TRIAL_REVIEW_WORDS,
            self::INTENT_QUALITY_OVERVIEW => self::QUALITY_OVERVIEW_WORDS,
            self::INTENT_FG_READINESS => self::READINESS_WORDS,
            self::INTENT_IPC_WITHOUT_IM => self::WITHOUT_IM_WORDS,
            self::INTENT_PROCESS_WATCH => self::PROCESS_WATCH_WORDS,
        ];
    }

    /**
     * Intents worth suggesting when a question is not understood.
     *
     * @return array<int, string>
     */
    public function suggestableIntents(): array
    {
        return [
            self::INTENT_MY_QUEUE,
            self::INTENT_TRIALS_BY_STATUS,
            self::INTENT_TRIAL_STATUS,
            self::INTENT_STUCK_TRIALS,
            self::INTENT_NOT_OK_HOTSPOTS,
            self::INTENT_WEIGHING_NORM,
            self::INTENT_SUMMARY,
            self::INTENT_MY_TRIALS,
            self::INTENT_LATEST_TRIALS,
            self::INTENT_SEARCH_TRIALS,
            self::INTENT_TRIAL_NOT_OK,
            self::INTENT_TRIAL_REVIEWS,
            self::INTENT_STEP_DURATION,
            self::INTENT_HOW_TO,
            self::INTENT_QUALITY_OVERVIEW,
            self::INTENT_FG_READINESS,
            self::INTENT_IPC_WITHOUT_IM,
            self::INTENT_PROCESS_WATCH,
        ];
    }

    /**
     * @param  array<int, string>  $taught  phrases an admin taught for how_to
     * @return array{intent:string, params:array<string, mixed>}|null
     */
    private function howTo(string $text, array $taught): ?array
    {
        $topic = $this->matchAliases($text, self::HOW_TO_TOPICS);

        $padded = ' '.$text;
        $strong = $this->containsAny($padded, self::HOW_TO_STRONG_WORDS) || $this->containsAny($text, $taught);
        $weak = $topic !== null && $this->containsAny($padded, self::HOW_TO_WEAK_WORDS);

        return $strong || $weak ? $this->result(self::INTENT_HOW_TO, ['topic' => $topic]) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function durationParams(string $text, ?string $productType): array
    {
        $stage = null;
        if ($this->containsAny($text, ['approval', 'approve', 'persetujuan', '승인'])) {
            $stage = 'approval';
        } elseif ($this->containsAny($text, ['review', 'direview', '검토', '리뷰'])) {
            $stage = 'review';
        } elseif ($this->containsAny($text, ['siapkan', 'menyiapkan', 'persiapan', 'prepare', 'preparation', 'draft', 'membuat', 'pembuatan', '준비', '작성'])) {
            $stage = 'prepare';
        }

        $department = null;
        if ($stage === 'review' && preg_match(self::DEPARTMENT_PATTERN, $text, $m)) {
            $department = strtoupper($m[1]) === 'PRD' ? 'PROD' : strtoupper($m[1]);
        }

        return ['stage' => $stage, 'department' => $department, 'product_type' => $productType];
    }

    /** The text to look for after "cari / search / find" (or before Korean 찾아), or null when there is none. */
    private function searchKeyword(string $text): ?string
    {
        $raw = null;
        if (preg_match(self::SEARCH_VERBS_PATTERN, $text, $m)) {
            $raw = $m[1];
        } elseif (preg_match(self::SEARCH_KOREAN_PATTERN, $text, $m)) {
            $raw = $m[1];
        }

        if ($raw === null) {
            return null;
        }

        $tokens = preg_split('/\s+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        while ($tokens !== [] && in_array($tokens[0], self::SEARCH_FILLER, true)) {
            array_shift($tokens);
        }
        while ($tokens !== [] && in_array(end($tokens), self::SEARCH_FILLER, true)) {
            array_pop($tokens);
        }

        $keyword = trim(implode(' ', $tokens), " \t\n\r\"'?.!");

        return mb_strlen($keyword) >= 2 ? mb_substr($keyword, 0, 60) : null;
    }

    /** The kind of smalltalk when the WHOLE message is a greeting/test/thanks/bye/ack, else null. */
    private function smalltalkKind(string $text): ?string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text) ?? '') ?? '');

        if ($clean === '' || mb_strlen($clean) > 40) {
            return null;
        }

        // "terima kasih banyak", "halo bot": drop one trailing address word, then match the whole phrase.
        $candidates = [$clean];
        foreach (self::SMALLTALK_ADDRESS as $word) {
            if (str_ends_with($clean, ' '.$word)) {
                $candidates[] = trim(mb_substr($clean, 0, mb_strlen($clean) - mb_strlen($word) - 1));
            }
        }

        foreach (self::SMALLTALK as $kind => $phrases) {
            foreach ($candidates as $candidate) {
                if (in_array($candidate, $phrases, true)) {
                    return $kind;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{intent:string, params:array<string, mixed>}
     */
    private function result(string $intent, array $params = []): array
    {
        return ['intent' => $intent, 'params' => $params];
    }

    /** @param array<int, string> $needles */
    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (mb_strpos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array<int, string>>  $aliases  canonical value => aliases, most specific first
     */
    private function matchAliases(string $text, array $aliases): ?string
    {
        foreach ($aliases as $canonical => $words) {
            if ($this->containsAny($text, $words)) {
                return $canonical;
            }
        }

        return null;
    }

    /** @param array<int, string> $productTypes */
    private function matchProductType(string $text, array $productTypes): ?string
    {
        // Longest name first so "Lip Tint" wins over a shorter "Lip".
        usort($productTypes, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($productTypes as $type) {
            $needle = mb_strtolower(trim($type));
            if ($needle !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u', $text)) {
                return $type;
            }
        }

        return null;
    }
}
