<?php

namespace App\Services\Ai\Bot\Guides;

use App\Services\Ai\Bot\FuzzyText;

/**
 * The user manual the chatbot answers from: one file per module in `resources/ai/guides/`, each guide written
 * in id / en / ko (format: see the README there). Pure text matching, no database and no network: a question
 * is compared with the example wordings (`ask`) and the title of every guide.
 *
 * @phpstan-type Guide array{area: string, link: ?string, can: ?string, title: array<string, string>, ask: array<string, list<string>>, who: array<string, string>, text: array<string, string>, steps: array<string, list<string>>, notes: array<string, list<string>>, related: list<string>}
 */
class GuideLibrary
{
    /** Nearly the words of the manual: answered at once from the written steps. Below this the AI picks. */
    public const DIRECT = 0.9;

    /** Good enough when there is no AI to ask. */
    public const FALLBACK = 0.7;

    /** Close enough to be offered as "did you mean". */
    public const NEAR = 0.45;

    private const MARGIN = 0.04;

    private const FAR = 0.2;

    /** Words of asking, not of the subject. */
    private const STOPWORDS = [
        'cara', 'caranya', 'gimana', 'gmn', 'gmna', 'gimna', 'bagaimana', 'bgmn', 'bgm', 'langkah', 'langkahnya', 'langkah-langkah', 'tutorial', 'untuk', 'utk',
        'saya', 'aku', 'kita', 'kami', 'mau', 'ingin', 'pengen', 'bisa', 'boleh', 'dong', 'ya', 'sih', 'kah', 'nya', 'yang', 'yg', 'di', 'ke', 'dan', 'ini', 'itu', 'pada', 'dengan',
        'dari', 'dia', 'jelasin', 'jelaskan', 'terangkan', 'donk', 'kalau', 'kalo', 'apa', 'adalah', 'tolong', 'bot', 'kak', 'min', 'agar', 'supaya', 'sebuah', 'satu', 'para', 'atau', 'nih', 'tuh', 'deh', 'halo', 'hai',
        'how', 'to', 'do', 'does', 'can', 'should', 'the', 'an', 'of', 'in', 'on', 'for', 'is', 'are', 'my', 'me', 'we', 'you', 'please', 'what', 'it', 'and', 'or', 'with',
        '방법', '방법은', '어떻게', '하나요', '해요', '해야', '하는', '있나요', '무엇인가요', '무엇', '뭐야',
    ];

    /** Different words for the same act or thing => one canonical word (after stemming). Acts weigh less than things. */
    private const SYNONYMS = [
        'tambah' => ['nambah', 'nambahin', 'tambahin', 'buat', 'bikin', 'buatin', 'create', 'add', 'new', 'baru', 'input', 'daftar', 'register', 'make', 'entri', 'entry', 'masuk', '추가', '등록', '생성', '만들기'],
        'ubah' => ['edit', 'ganti', 'update', 'change', 'koreksi', 'betul', 'benar', 'modify', '수정', '변경'],
        'hapus' => ['delete', 'remove', 'buang', 'hilang', '삭제'],
        'isi' => ['fill', 'lengkap', 'complete', '작성', '입력'],
        'lihat' => ['cek', 'check', 'view', 'see', 'buka', 'open', 'cari', 'find', 'search', '조회', '확인'],
        'unduh' => ['download', 'export', 'ekspor', 'cetak', 'print', '다운로드', '인쇄'],
        'kirim' => ['submit', 'aju', 'send', 'request', '제출'],
        'setuju' => ['approve', 'approval', 'sah', 'acc', '승인'],
        'review' => ['tinjau', 'periksa', 'reviu', '검토', '리뷰'],
        'customer' => ['pelanggan', 'klien', 'client', 'custumer', 'costumer', 'kustomer', 'cust', '고객', '고객사'],
        'brand' => ['merek', 'merk', '브랜드'],
        'mesin' => ['machine', 'equipment', 'alat', '설비', '기계'],
        'foto' => ['photo', 'gambar', 'picture', 'lampir', 'attachment', 'attach', 'unggah', 'upload', '사진', '첨부'],
        'timbang' => ['timbangan', 'penimbangan', 'nimbang', 'weigh', 'weighing', 'berat', 'weight', '칭량', '중량'],
        'risiko' => ['risk', 'resiko', '위험', '리스크'],
        'nomor' => ['number', 'no', 'nomer', '번호'],
        'arti' => ['maksud', 'artinya', 'mean', 'meaning', 'definisi', 'pengertian', '의미', '뜻'],
        'beda' => ['bedanya', 'perbedaan', 'difference', 'different', '차이'],
        'user' => ['pengguna', 'akun', 'account', '사용자', '계정'],
        'alur' => ['flow', 'flownya', 'workflow', 'proses', 'prosedur', 'tahap', 'tahapan', 'urut', 'urutan', 'process', 'procedure', '절차', '흐름'],
        'taut' => ['hubung', 'hubungin', 'konek', 'konekin', 'dikonekin', 'koneksi', 'connect', 'link', 'linked', 'sambung', 'nyambung', 'nyambungin', 'disambungin', 'kait', '연결'],
        'tangan' => ['ttd', 'sign', 'signature', '서명'],
        'sandi' => ['password', 'pasword', 'passwd', '비밀번호'],
    ];

    /** Acts are shared by most guides, so on their own they must never decide. */
    private const ACTS = ['tambah', 'ubah', 'hapus', 'isi', 'lihat', 'unduh', 'kirim', 'arti', 'beda'];

    private const ACT_WEIGHT = 0.45;

    /** A word no guide knows ("maybelline") says little about which guide is meant. */
    private const UNKNOWN_WEIGHT = 0.6;

    /** @var array<string, Guide>|null */
    private ?array $guides = null;

    /** @var array<string, list<list<string>>>|null slug => token list per wording */
    private ?array $index = null;

    /** @var array<string, float> */
    private array $weights = [];

    public function __construct(private readonly ?string $directory = null) {}

    /** @return array<string, Guide> */
    public function all(): array
    {
        if ($this->guides !== null) {
            return $this->guides;
        }

        $this->guides = [];
        foreach (glob(($this->directory ?? resource_path('ai/guides')).'/*.php') ?: [] as $file) {
            $area = basename($file, '.php');
            foreach ((array) require $file as $slug => $guide) {
                $this->guides[(string) $slug] = [
                    'area' => $area,
                    'link' => $guide['link'] ?? null,
                    'can' => $guide['can'] ?? null,
                    'title' => $guide['title'] ?? [],
                    'ask' => $guide['ask'] ?? [],
                    'who' => $guide['who'] ?? [],
                    'text' => $guide['text'] ?? [],
                    'steps' => $guide['steps'] ?? [],
                    'notes' => $guide['notes'] ?? [],
                    'related' => $guide['related'] ?? [],
                ];
            }
        }

        return $this->guides;
    }

    /** @return Guide|null */
    public function find(?string $slug): ?array
    {
        return $slug === null ? null : ($this->all()[$slug] ?? null);
    }

    /**
     * Guides that fit the question, best first.
     *
     * @return array<string, float> slug => score 0..1
     */
    public function rank(string $question, int $limit = 25): array
    {
        $index = $this->index();
        $asked = array_values(array_unique(self::tokens($question)));
        if ($asked === [] || array_diff($asked, self::ACTS) === []) {
            return [];
        }

        // How close each word of the question is to every word the guides use, computed once.
        $near = [];
        $weight = [];
        foreach ($asked as $token) {
            $near[$token] = [];
            foreach ($this->weights as $word => $w) {
                $similarity = FuzzyText::tokenSimilarity($token, (string) $word);
                if ($similarity > 0) {
                    $near[$token][$word] = $similarity;
                }
            }
            arsort($near[$token]);
            $closest = array_key_first($near[$token]);
            $weight[$token] = $closest === null ? self::UNKNOWN_WEIGHT : $this->weights[$closest];
        }
        $total = array_sum($weight);

        $scores = [];
        foreach ($index as $slug => $wordings) {
            $best = 0.0;
            foreach ($wordings as $words) {
                $covered = 0.0;
                $used = [];
                foreach ($asked as $token) {
                    $hit = 0.0;
                    foreach ($words as $word) {
                        $similarity = $near[$token][$word] ?? 0.0;
                        $hit = max($hit, $similarity);
                        $used[$word] = max($used[$word] ?? 0.0, $similarity);
                    }
                    $covered += $hit * $weight[$token];
                }
                if ($covered <= 0) {
                    continue;
                }
                $have = $want = 0.0;
                foreach ($words as $word) {
                    $have += ($used[$word] ?? 0.0) * $this->weights[$word];
                    $want += $this->weights[$word];
                }
                $best = max($best, 0.6 * $covered / $total + 0.4 * $have / $want);
            }
            if ($best > 0.15) {
                $scores[$slug] = round($best, 4);
            }
        }
        arsort($scores);

        return array_slice($scores, 0, $limit, true);
    }

    /**
     * The one guide that clearly fits, or null when it is a guess.
     *
     * @param  array<string, float>  $ranked  result of rank()
     */
    public static function winner(array $ranked, float $bar = self::DIRECT): ?string
    {
        $slugs = array_keys($ranked);
        if ($slugs === []) {
            return null;
        }
        $score = $ranked[$slugs[0]];
        $lead = $score - ($ranked[$slugs[1] ?? ''] ?? 0.0);
        // Far ahead of everything else counts as clear a little earlier.
        $clear = ($score >= $bar && $lead >= self::MARGIN) || ($score >= $bar - 0.05 && $lead >= self::FAR);

        return $clear ? (string) $slugs[0] : null;
    }

    /**
     * Text in the wanted language, Indonesian when it is missing.
     *
     * @template T
     *
     * @param  array<string, T>  $texts
     * @param  T  $default
     * @return T
     */
    public static function in(array $texts, string $locale, mixed $default): mixed
    {
        return $texts[$locale] ?? $texts['id'] ?? $default;
    }

    /** @return list<string> */
    public static function tokens(string $text): array
    {
        static $canonical = null;
        if ($canonical === null) {
            $canonical = [];
            foreach (self::SYNONYMS as $word => $others) {
                foreach ([$word, ...$others] as $other) {
                    $canonical[$other] = $word;
                }
            }
        }

        $tokens = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array($word, self::STOPWORDS, true) || (mb_strlen($word) < 2 && ! ctype_digit($word))) {
                continue;
            }
            $stem = $canonical[$word] ?? self::stem($word);
            $tokens[] = $canonical[$stem] ?? $stem;
        }

        return $tokens;
    }

    /** Light Indonesian stemmer; both sides go through it, so an imperfect stem still matches itself. */
    private static function stem(string $word): string
    {
        if (preg_match('/^[a-z]{5,}$/', $word) !== 1) {
            return $word;
        }
        $stem = preg_replace('/(?:nya|kan)$/', '', $word) ?? $word;
        foreach (['/^meny(?=[aiueo])/' => 's', '/^(?:meng|peng)(?=[aiueogkh])/' => '', '/^(?:mem|pem)(?=[bpf])/' => '', '/^mem(?=[aiueo])/' => 'p', '/^(?:men|pen)(?=[dcjtsz])/' => '', '/^men(?=[aiueo])/' => 't', '/^me(?=[lrwymn])/' => '', '/^(?:di|ber|ter)(?=[a-z]{4,})/' => ''] as $pattern => $replacement) {
            $next = preg_replace($pattern, $replacement, $stem, 1, $count) ?? $stem;
            if ($count > 0) {
                $stem = $next;
                break;
            }
        }

        return mb_strlen($stem) >= 3 ? $stem : $word;
    }

    /** @return array<string, list<list<string>>> */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $this->index = [];
        $documents = [];
        foreach ($this->all() as $slug => $guide) {
            $this->index[$slug] = [];
            $words = [];
            foreach ([...array_values($guide['title']), ...array_merge(...array_values($guide['ask']))] as $wording) {
                $tokens = array_values(array_unique(self::tokens($wording)));
                if ($tokens !== []) {
                    $this->index[$slug][] = $tokens;
                    $words = [...$words, ...$tokens];
                }
            }
            foreach (array_unique($words) as $word) {
                $documents[$word] = ($documents[$word] ?? 0) + 1;
            }
        }

        $count = max(1, count($this->index));
        foreach ($documents as $word => $n) {
            $this->weights[$word] = in_array($word, self::ACTS, true) ? self::ACT_WEIGHT : 1 + 0.35 * log($count / $n);
        }

        return $this->index;
    }
}
