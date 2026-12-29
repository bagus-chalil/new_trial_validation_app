<?php

namespace App\Services\Ai\Bot\Data;

use App\Models\Improvement;
use App\Models\Mixing;
use App\Models\Project;
use App\Models\Tooling;
use App\Models\Trial;
use App\Models\TrialResult;
use App\Models\TrialReview;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Policies\ImprovementPolicy;
use App\Services\Validation\IpcBatchLookup;
use App\Services\Validation\ValidationRoles;
use App\Support\ProjectOptions;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The closed list of data the bot may read, and how. The AI only ever sees names, descriptions and allowed
 * filter values (forPrompt()); every SQL expression lives here, so a model answer can never become SQL.
 *
 * Each dataset's base query carries the asking user's own access rights (the same scopes and rules as the
 * list pages). Names of people are not a measure, dimension or filter anywhere, on purpose.
 *
 * @phpstan-type Filter array{description: string, values?: list<string>, apply: Closure(Builder, string): mixed}
 * @phpstan-type Dataset array{
 *     description: string,
 *     query: Closure(User): ?Builder,
 *     date: literal-string,
 *     dates?: array<string, literal-string>,
 *     measures: array<string, array{description: string, sql?: literal-string, unit: string, having?: literal-string}>,
 *     dimensions: array<string, array{description: string, sql?: literal-string, json?: literal-string}>,
 *     filters: array<string, Filter>,
 *     list: array<literal-string, literal-string>,
 *     link: ?string
 * }
 */
class DataCatalog
{
    private const RISKS = ['Low', 'Medium', 'High'];

    private const TRIAL_STATUSES = ['Draft', 'In Review', 'Ready for Approval', 'Approved', 'Need Revision', 'Rejected'];

    private const DEPARTMENTS = ['PROD', 'RNI', 'QAC', 'PRNI', 'PIE'];

    /** Older rows carry the former codes PRD and PI; each is one department with PROD / PIE (User::normalizeReviewDepartment). */
    private const DEPARTMENT_SQL = "(CASE UPPER(TRIM(v.department)) WHEN 'PRD' THEN 'PROD' WHEN 'PI' THEN 'PIE' ELSE UPPER(TRIM(v.department)) END)";

    /** @var array<string, Dataset>|null */
    private ?array $datasets = null;

    /** @return array<string, Dataset> */
    public function datasets(): array
    {
        return $this->datasets ??= [
            'trials' => $this->trials(),
            'trial_parameters' => $this->trialParameters(),
            'reviews' => $this->reviews(),
            'mixings' => $this->mixings(),
            'assessments' => $this->assessments(),
            'toolings' => $this->toolings(),
            'improvements' => $this->improvements(),
            'projects' => $this->projects(),
            'ipc_batches' => $this->ipcBatches(),
        ];
    }

    /**
     * What the AI gets to see: names, descriptions, allowed values.
     *
     * @return list<array<string, mixed>>
     */
    public function forPrompt(): array
    {
        $out = [];
        foreach ($this->datasets() as $name => $ds) {
            $measures = [];
            foreach ([...$ds['measures'], 'list' => ['description' => 'daftar rinciannya, untuk pertanyaan apa saja / mana saja']] as $key => $m) {
                $measures[] = ['name' => $key, 'description' => $m['description']];
            }
            $dimensions = [];
            foreach ($ds['dimensions'] as $key => $d) {
                $dimensions[] = ['name' => $key, 'description' => $d['description']];
            }
            $filters = [];
            foreach ($this->filters($name) as $key => $f) {
                $filters[] = ['name' => $key, 'description' => $f['description'], 'values' => $f['values'] ?? []];
            }
            $out[] = ['name' => $name, 'description' => $ds['description'], 'measures' => $measures, 'dimensions' => $dimensions, 'filters' => $filters];
        }

        return $out;
    }

    /**
     * Dataset filters plus, where a dataset has more than one meaningful date, the choice of date.
     *
     * @return array<string, Filter>
     */
    public function filters(string $dataset): array
    {
        $ds = $this->datasets()[$dataset];
        $filters = $ds['filters'];
        if (isset($ds['dates'])) {
            $filters['date_basis'] = [
                'description' => 'tanggal yang dipakai periode; isi approved bila pertanyaan soal kapan disetujui/selesai',
                'values' => array_keys($ds['dates']),
                'apply' => fn (Builder $q, string $v) => null,
            ];
        }

        return $filters;
    }

    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function monthSql(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    /**
     * @param  literal-string  $from
     * @param  literal-string  $to
     * @return literal-string
     */
    private static function daysSql(string $from, string $to): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "(julianday({$to}) - julianday({$from}))"
            : "(TIMESTAMPDIFF(MINUTE, {$from}, {$to}) / 1440)";
    }

    /**
     * @param  array<int, string>  $values
     * @return Filter
     */
    private function enum(string $column, string $description, array $values): array
    {
        return ['description' => $description, 'values' => array_values($values), 'apply' => fn (Builder $q, string $v) => $q->where($column, $v)];
    }

    /**
     * @param  list<string>  $columns
     * @return Filter
     */
    private function text(array $columns, string $description): array
    {
        return ['description' => $description, 'apply' => function (Builder $q, string $v) use ($columns) {
            $like = '%'.addcslashes($v, '%_\\').'%';
            $q->where(function (Builder $w) use ($columns, $like) {
                foreach ($columns as $column) {
                    $w->orWhere($column, 'like', $like);
                }
            });
        }];
    }

    /**
     * "Belum selesai": everything that has not reached one of the closing statuses.
     *
     * @param  list<string>  $closed
     * @return Filter
     */
    private function open(string $column, array $closed): array
    {
        return [
            'description' => 'yes = belum selesai / belum approved / masih berjalan, no = sudah selesai',
            'values' => ['yes', 'no'],
            'apply' => fn (Builder $q, string $v) => $v === 'yes' ? $q->whereNotIn($column, $closed) : $q->whereIn($column, $closed),
        ];
    }

    /**
     * Distinct stored values of a short categorical column, for the prompt and the allow-list.
     *
     * @return list<string>
     */
    private function distinct(string $table, string $column): array
    {
        return Cache::remember("bot-data-values:{$table}.{$column}", 600, fn () => array_values(DB::table($table)
            ->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->limit(40)->pluck($column)
            ->map(fn ($v) => mb_substr((string) $v, 0, 80))->all()));
    }

    /** Ids of the trials this user may see, as a sub-query (same row-level scope as every trial list). */
    private function visibleTrialIds(User $user): Builder
    {
        return Trial::query()->visibleTo($user)->select('trials_header.id')->toBase();
    }

    /** @return Dataset */
    private function trials(): array
    {
        $anyNotOk = fn (Builder $sub) => $sub->select(DB::raw(1))->from('trials_results as nr')
            ->whereColumn('nr.trial_id', 'h.id')->where('nr.decision', 'NOT OK');

        return [
            'description' => 'Trial validasi filling/packing: jumlah, status, jenis kemasan, mesin, risiko, lama proses',
            'query' => fn (User $user) => Trial::query()->from('trials_header as h')->toBase()->whereIn('h.id', $this->visibleTrialIds($user)),
            'date' => 'h.created_at',
            'dates' => ['created' => 'h.created_at', 'approved' => 'h.approved_at', 'trial_date' => 'h.validation_date'],
            'measures' => [
                'count' => ['description' => 'jumlah trial', 'sql' => 'COUNT(*)', 'unit' => 'count'],
                'avg_days_to_approval' => [
                    'description' => 'rata-rata hari dari trial dibuat sampai approved (hanya trial Approved)',
                    'sql' => "AVG(CASE WHEN h.progress_status = 'Approved' AND h.approved_at IS NOT NULL THEN ".self::daysSql('h.created_at', 'h.approved_at').' END)',
                    'unit' => 'days',
                ],
            ],
            'dimensions' => [
                'status' => ['description' => 'status trial', 'sql' => 'h.progress_status'],
                'product_type' => ['description' => 'jenis kemasan/produk (Tube, Bottle, ...)', 'sql' => 'h.product_type'],
                'category' => ['description' => 'kategori validasi', 'sql' => 'h.validation_category'],
                'risk' => ['description' => 'tingkat risiko', 'sql' => 'h.risk_level'],
                'machine' => ['description' => 'mesin yang dipakai', 'json' => 'h.machine_used'],
                'scope' => ['description' => 'lingkup validasi (Filling, Shrink, ...)', 'json' => 'h.validation_scope'],
                'product' => ['description' => 'nama produk', 'sql' => 'h.product_name'],
                'month' => ['description' => 'per bulan (tren)', 'sql' => ''],
            ],
            'filters' => [
                'status' => $this->enum('h.progress_status', 'status trial', self::TRIAL_STATUSES),
                'open' => $this->open('h.progress_status', ['Approved', 'Rejected']),
                'product_type' => $this->enum('h.product_type', 'jenis kemasan/produk', $this->distinct('trials_header', 'product_type')),
                'category' => $this->enum('h.validation_category', 'kategori validasi', $this->distinct('trials_header', 'validation_category')),
                'risk' => $this->enum('h.risk_level', 'tingkat risiko', self::RISKS),
                'machine' => $this->text(['h.machine_used'], 'sebagian nama atau kode mesin'),
                'scope' => $this->text(['h.validation_scope'], 'sebagian nama lingkup validasi, mis. coding, shrink'),
                'product' => $this->text(['h.product_name', 'h.finish_good_code', 'h.trial_code'], 'sebagian nama produk, brand, atau kode FG'),
                'not_ok' => [
                    'description' => 'yes = punya parameter NOT OK, no = tidak punya',
                    'values' => ['yes', 'no'],
                    'apply' => fn (Builder $q, string $v) => $v === 'yes' ? $q->whereExists($anyNotOk) : $q->whereNotExists($anyNotOk),
                ],
                'mine' => [
                    'description' => 'yes = hanya trial yang dibuat penanya sendiri (trial saya)',
                    'values' => ['yes'],
                    'apply' => fn (Builder $q, string $v) => $q->whereRaw('LOWER(TRIM(h.created_by)) = ?', [mb_strtolower(trim((string) auth()->user()?->email))]),
                ],
            ],
            'list' => ['code' => 'h.trial_code', 'product' => 'h.product_name', 'status' => 'h.progress_status', 'id' => 'h.id'],
            'link' => null,
        ];
    }

    /** @return Dataset */
    private function trialParameters(): array
    {
        return [
            'description' => 'Hasil pemeriksaan parameter validasi pada trial (OK / NOT OK), untuk mencari parameter bermasalah',
            'query' => fn (User $user) => TrialResult::query()->from('trials_results as r')->toBase()
                ->join('trials_header as h', 'h.id', '=', 'r.trial_id')
                ->join('validation_parameters as p', 'p.id', '=', 'r.parameter_id')
                ->whereIn('r.decision', ['OK', 'NOT OK'])
                ->whereIn('r.trial_id', $this->visibleTrialIds($user)),
            'date' => 'h.created_at',
            'measures' => [
                'not_ok_count' => ['description' => 'jumlah hasil NOT OK', 'sql' => "SUM(CASE WHEN r.decision = 'NOT OK' THEN 1 ELSE 0 END)", 'unit' => 'count', 'having' => "SUM(CASE WHEN r.decision = 'NOT OK' THEN 1 ELSE 0 END) > 0"],
                'not_ok_rate' => ['description' => 'persentase NOT OK dari yang diperiksa', 'sql' => "100.0 * SUM(CASE WHEN r.decision = 'NOT OK' THEN 1 ELSE 0 END) / COUNT(*)", 'unit' => 'percent', 'having' => 'COUNT(*) >= 5'],
                'checked_count' => ['description' => 'jumlah pemeriksaan OK + NOT OK', 'sql' => 'COUNT(*)', 'unit' => 'count'],
            ],
            'dimensions' => [
                'parameter' => ['description' => 'nama parameter', 'sql' => 'p.parameter_name'],
                'product_type' => ['description' => 'jenis kemasan/produk', 'sql' => 'h.product_type'],
                'month' => ['description' => 'per bulan (tren)', 'sql' => ''],
            ],
            'filters' => [
                'product_type' => $this->enum('h.product_type', 'jenis kemasan/produk', $this->distinct('trials_header', 'product_type')),
                'parameter' => $this->text(['p.parameter_name'], 'sebagian nama parameter'),
                'decision' => $this->enum('r.decision', 'hasil pemeriksaan, untuk measure list', ['OK', 'NOT OK']),
            ],
            'list' => ['code' => 'h.trial_code', 'product' => 'h.product_name', 'parameter' => 'p.parameter_name', 'status' => 'r.decision', 'remark' => 'r.remark', 'id' => 'h.id'],
            'link' => null,
        ];
    }

    /** @return Dataset */
    private function reviews(): array
    {
        return [
            'description' => 'Review departemen pada putaran review trial yang sedang berjalan (sudah / belum direview)',
            'query' => fn (User $user) => TrialReview::query()->from('trials_review as v')->toBase()
                ->join('trials_header as h', 'h.id', '=', 'v.trial_id')
                ->whereRaw('v.review_round = h.revision_no + 1')
                ->whereIn('v.trial_id', $this->visibleTrialIds($user)),
            'date' => 'h.created_at',
            'measures' => ['count' => ['description' => 'jumlah review', 'sql' => 'COUNT(*)', 'unit' => 'count']],
            'dimensions' => [
                'department' => ['description' => 'departemen reviewer', 'sql' => self::DEPARTMENT_SQL],
                'review_status' => ['description' => 'Pending (belum) atau Reviewed (sudah)', 'sql' => 'v.status'],
                'product_type' => ['description' => 'jenis kemasan/produk', 'sql' => 'h.product_type'],
                'month' => ['description' => 'per bulan trial dibuat (tren)', 'sql' => ''],
            ],
            'filters' => [
                'department' => [
                    'description' => 'departemen reviewer (PI ditulis PIE, PRD/produksi ditulis PROD)',
                    'values' => self::DEPARTMENTS,
                    'apply' => fn (Builder $q, string $v) => $q->whereRaw(self::DEPARTMENT_SQL.' = ?', [$v]),
                ],
                'review_status' => $this->enum('v.status', 'Pending = belum direview, Reviewed = sudah', ['Pending', 'Reviewed']),
                'product_type' => $this->enum('h.product_type', 'jenis kemasan/produk', $this->distinct('trials_header', 'product_type')),
            ],
            'list' => ['code' => 'h.trial_code', 'product' => 'h.product_name', 'department' => 'v.department', 'status' => 'v.status', 'id' => 'h.id'],
            'link' => null,
        ];
    }

    /** @return Dataset */
    private function mixings(): array
    {
        return [
            'description' => 'Validasi mixing (pembuatan bulk): 1st batch, pilot, rework',
            'query' => fn (User $user) => Mixing::query()->from('vd_mixings as m')->toBase()->whereNull('m.deleted_at')
                ->when(! $user->isAdmin(), fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('m.progress_status', '!=', 'Draft')
                    ->orWhereRaw('LOWER(TRIM(m.created_by)) = ?', [mb_strtolower(trim($user->email))]))),
            'date' => 'm.created_at',
            'measures' => ['count' => ['description' => 'jumlah mixing', 'sql' => 'COUNT(*)', 'unit' => 'count']],
            'dimensions' => [
                'status' => ['description' => 'status mixing', 'sql' => 'm.progress_status'],
                'mixing_type' => ['description' => 'tipe mixing', 'sql' => 'm.mixing_type'],
                'risk' => ['description' => 'tingkat risiko', 'sql' => 'm.risk_level'],
                'month' => ['description' => 'per bulan (tren)', 'sql' => ''],
            ],
            'filters' => [
                'status' => $this->enum('m.progress_status', 'status mixing', self::TRIAL_STATUSES),
                'open' => $this->open('m.progress_status', ['Approved', 'Rejected']),
                'risk' => $this->enum('m.risk_level', 'tingkat risiko', self::RISKS),
                'product' => $this->text(['m.product_name', 'm.mixing_code'], 'sebagian nama produk atau kode mixing'),
            ],
            'list' => ['code' => 'm.mixing_code', 'product' => 'm.product_name', 'status' => 'm.progress_status'],
            'link' => 'mixings.index',
        ];
    }

    /** @return Dataset */
    private function assessments(): array
    {
        return [
            'description' => 'Validation Assessment: permintaan validasi produk baru/perubahan, per customer dan bulan penjualan',
            'query' => fn (User $user) => $user->can('viewAny', ValidationAssessment::class)
                ? ValidationAssessment::query()->from('vd_assessments as a')->toBase()->whereNull('a.deleted_at')
                : null,
            'date' => 'a.receive_date',
            'measures' => ['count' => ['description' => 'jumlah assessment', 'sql' => 'COUNT(*)', 'unit' => 'count']],
            'dimensions' => [
                'customer' => ['description' => 'customer / klien', 'sql' => 'a.client'],
                'packaging_type' => ['description' => 'jenis kemasan', 'sql' => 'a.packaging_type'],
                'risk' => ['description' => 'tingkat risiko', 'sql' => 'a.risk_level'],
                'sales_month' => ['description' => 'bulan penjualan', 'sql' => 'a.sales_month'],
                'month' => ['description' => 'per bulan diterima (tren)', 'sql' => ''],
            ],
            'filters' => [
                'customer' => $this->text(['a.client'], 'sebagian nama atau kode customer'),
                'packaging_type' => $this->enum('a.packaging_type', 'jenis kemasan', $this->distinct('vd_assessments', 'packaging_type')),
                'risk' => $this->enum('a.risk_level', 'tingkat risiko', self::RISKS),
                'product' => $this->text(['a.product_name', 'a.brand'], 'sebagian nama produk atau brand'),
            ],
            'list' => ['product' => 'a.product_name', 'customer' => 'a.client', 'risk' => 'a.risk_level'],
            'link' => 'validation.assessments.index',
        ];
    }

    /** @return Dataset */
    private function toolings(): array
    {
        return [
            'description' => 'Check Tooling: pengecekan kemasan baru sebelum produksi (PRNI, RNI, PIE, Production)',
            'query' => fn (User $user) => Tooling::query()->from('pm_toolings as t')->toBase()->whereNull('t.deleted_at')
                ->whereIn('t.id', Tooling::query()->visibleTo($user)->select('id')->toBase()),
            'date' => 't.request_date',
            'measures' => ['count' => ['description' => 'jumlah check tooling', 'sql' => 'COUNT(*)', 'unit' => 'count']],
            'dimensions' => [
                'status' => ['description' => 'status check tooling', 'sql' => 't.status'],
                'customer' => ['description' => 'customer / klien', 'sql' => "COALESCE(NULLIF(t.client_name, ''), t.client_code)"],
                'packaging_type' => ['description' => 'jenis kemasan', 'sql' => 't.packaging_type'],
                'risk' => ['description' => 'tingkat risiko', 'sql' => 't.risk_level'],
                'month' => ['description' => 'per bulan permintaan (tren)', 'sql' => ''],
            ],
            'filters' => [
                'status' => $this->enum('t.status', 'status check tooling', $this->distinct('pm_toolings', 'status')),
                'open' => $this->open('t.status', ['Approved', 'Ditolak']),
                'customer' => $this->text(['t.client_name', 't.client_code'], 'sebagian nama atau kode customer'),
                'risk' => $this->enum('t.risk_level', 'tingkat risiko', self::RISKS),
                'product' => $this->text(['t.product_name', 't.brand', 't.doc_code'], 'sebagian nama produk, brand, atau kode dokumen'),
            ],
            'list' => ['code' => 't.doc_code', 'product' => 't.product_name', 'status' => 't.status'],
            'link' => 'projects.toolings.index',
        ];
    }

    /** @return Dataset */
    private function improvements(): array
    {
        return [
            'description' => 'Permintaan improvement dari department lain atau laporan trial (Self Improvement PIE ada di data project)',
            'query' => fn (User $user) => Improvement::query()->from('pm_improvements as i')->toBase()->whereNull('i.deleted_at')
                ->where('i.source', '!=', Improvement::SOURCE_SELF)
                ->when(! app(ImprovementPolicy::class)->seesAll($user), fn (Builder $q) => $q->where('i.submitted_by_user_id', $user->id)),
            'date' => 'i.submitted_at',
            'measures' => ['count' => ['description' => 'jumlah improvement', 'sql' => 'COUNT(*)', 'unit' => 'count']],
            'dimensions' => [
                'status' => ['description' => 'status improvement', 'sql' => 'i.status'],
                'department' => ['description' => 'departemen pengusul', 'sql' => 'i.department'],
                'month' => ['description' => 'per bulan diusulkan (tren)', 'sql' => ''],
            ],
            'filters' => [
                'status' => $this->enum('i.status', 'status improvement', $this->distinct('pm_improvements', 'status')),
                'open' => $this->open('i.status', ['Selesai', 'Ditolak', 'Tidak Perlu Improvement']),
                'keyword' => $this->text(['i.title'], 'sebagian judul improvement'),
            ],
            'list' => ['product' => 'i.title', 'status' => 'i.status'],
            'link' => 'projects.improvements.index',
        ];
    }

    /** @return Dataset */
    private function projects(): array
    {
        return [
            'description' => 'Project PIE: mesin, tooling NPD, improvement, beserta progresnya',
            'query' => fn (User $user) => ValidationRoles::canViewProjects($user)
                ? Project::effectiveQuery()
                : null,
            'date' => 'j.start_date',
            'measures' => [
                'count' => ['description' => 'jumlah project', 'sql' => 'COUNT(*)', 'unit' => 'count'],
                'avg_progress' => ['description' => 'rata-rata progres (%)', 'sql' => 'AVG(j.progress)', 'unit' => 'percent'],
            ],
            'dimensions' => [
                'status' => ['description' => 'status project', 'sql' => 'j.status'],
                'category' => ['description' => 'kategori project', 'sql' => 'j.category'],
                'priority' => ['description' => 'prioritas', 'sql' => 'j.priority'],
                'month' => ['description' => 'per bulan mulai (tren)', 'sql' => ''],
            ],
            'filters' => [
                'status' => $this->enum('j.status', 'status project; Delayed = lewat tanggal selesai', ProjectOptions::PROJECT_STATUSES),
                'open' => $this->open('j.status', ['Completed']),
                'category' => $this->enum('j.category', 'kategori project', $this->distinct('pm_projects', 'category')),
                'priority' => $this->enum('j.priority', 'prioritas', self::RISKS),
                'keyword' => $this->text(['j.name', 'j.code'], 'sebagian nama atau kode project'),
            ],
            'list' => ['code' => 'j.code', 'product' => 'j.name', 'status' => 'j.status'],
            'link' => 'projects.index',
        ];
    }

    /**
     * Read-only look into the separate IPC database (same connection as Product Journey).
     *
     * @return Dataset
     */
    private function ipcBatches(): array
    {
        return [
            'description' => 'Batch IPC (In Process Control) di produksi: jumlah per line, tahap, dan produk',
            'query' => fn (User $user) => DB::connection(IpcBatchLookup::CONNECTION)->table('ipc_batches as b')
                ->join('master_products as p', 'p.id', '=', 'b.master_product_id')
                ->leftJoin('master_lines as l', 'l.id', '=', 'b.master_line_id')
                ->whereNull('b.deleted_at'),
            'date' => 'b.created_at',
            'measures' => ['count' => ['description' => 'jumlah batch IPC', 'sql' => 'COUNT(*)', 'unit' => 'count']],
            'dimensions' => [
                'stage' => ['description' => 'tahap IPC sekarang', 'sql' => 'b.current_stage'],
                'line' => ['description' => 'line produksi', 'sql' => 'l.name'],
                'product' => ['description' => 'nama produk', 'sql' => 'p.product_name'],
                'month' => ['description' => 'per bulan (tren)', 'sql' => ''],
            ],
            'filters' => [
                'stage' => $this->enum('b.current_stage', 'tahap IPC; completed = selesai', ['startup', 'filling', 'packing', 'finished', 'approval', 'print', 'completed']),
                'open' => $this->open('b.current_stage', ['completed']),
                'line' => $this->text(['l.name', 'l.code'], 'sebagian nama line'),
                'product' => $this->text(['p.product_name', 'p.fg_code'], 'sebagian nama produk atau kode FG'),
            ],
            'list' => ['code' => 'b.no_batch', 'product' => 'p.product_name', 'status' => 'b.current_stage'],
            'link' => null,
        ];
    }
}
