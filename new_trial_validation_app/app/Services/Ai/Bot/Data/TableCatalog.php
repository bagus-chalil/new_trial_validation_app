<?php

namespace App\Services\Ai\Bot\Data;

use App\Models\Tooling;
use App\Models\Trial;
use App\Models\User;
use App\Services\Validation\ValidationRoles;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The closed list of tables the bot may search row by row (TableScanner), next to the counting datasets of
 * DataCatalog. Each entry says who may read it, with the same rule as the page that shows the data, and
 * which columns are searched and shown. `values` names the
 * columns with a short fixed vocabulary (table, column): the AI is told what they may hold.
 *
 * Not on the list, on purpose: accounts, sessions, tokens, logs, notifications and settings, and in the
 * listed tables every column with a person, e-mail, phone number or signature. A new table = one entry here
 * plus its labels in lang/{id,en,ko}/table_scan.php.
 *
 * @phpstan-type Source array{
 *     query: Closure(User): ?Builder,
 *     columns: non-empty-array<literal-string, literal-string>,
 *     order: literal-string,
 *     values?: array<string, array{0: string, 1: string}>,
 *     trial?: literal-string,
 *     link?: string
 * }
 */
class TableCatalog
{
    /** @var array<string, Source>|null */
    private ?array $sources = null;

    public function __construct(private readonly DataCatalog $datasets) {}

    /** @return array<string, Source> */
    public function sources(): array
    {
        return $this->sources ??= [...$this->trialSources(), ...$this->validationSources(), ...$this->projectSources(), ...$this->masterSources()];
    }

    /**
     * What the AI gets to see: table names, what they hold, and column labels.
     *
     * @return list<array{name: string, description: string, columns: list<string>}>
     */
    public function forPrompt(): array
    {
        $out = [];
        foreach ($this->sources() as $name => $source) {
            $out[] = [
                'name' => $name,
                'description' => (string) __('table_scan.about.'.$name, [], 'id'),
                'columns' => array_map(function (string $c) use ($name) {
                    $values = $this->values($name)[$c] ?? [];

                    return __('table_scan.cols.'.$c, [], 'id').($values === [] ? '' : ' ('.implode(' / ', $values).')');
                }, array_keys($source['columns'])),
            ];
        }

        return $out;
    }

    /**
     * What the fixed-vocabulary columns of a table hold at the moment.
     *
     * @return array<string, list<string>>
     */
    public function values(string $source): array
    {
        $out = [];
        foreach ($this->sources()[$source]['values'] ?? [] as $key => [$table, $column]) {
            $out[$key] = Cache::remember("bot-scan-values:{$table}.{$column}", 600, fn () => array_values(DB::table($table)
                ->whereNotNull($column)->where($column, '!=', '')->distinct()->orderBy($column)->limit(12)->pluck($column)
                ->map(fn ($v) => mb_substr(trim((string) $v), 0, 30))->all()));
        }

        return $out;
    }

    /** @return Closure(User): ?Builder the counting dataset's own query, so both share one access rule */
    private function dataset(string $name): Closure
    {
        return fn (User $user) => $this->datasets->datasets()[$name]['query']($user);
    }

    /**
     * A table that hangs off a trial, limited to the trials this user may see.
     *
     * @param  literal-string  $table
     * @return Closure(User): Builder
     */
    private function ofTrial(string $table): Closure
    {
        return fn (User $user) => DB::table($table.' as x')->join('trials_header as h', 'h.id', '=', 'x.trial_id')
            ->whereIn('h.id', Trial::query()->visibleTo($user)->select('trials_header.id')->toBase());
    }

    /**
     * A table that hangs off a Product Journey (readable by every signed-in user, see ValidationCasePolicy).
     *
     * @param  literal-string  $table
     * @return Closure(User): Builder
     */
    private function ofCase(string $table): Closure
    {
        return fn (User $user) => DB::table($table.' as x')->join('vd_cases as c', 'c.id', '=', 'x.case_id')->whereNull('c.deleted_at');
    }

    /**
     * @param  literal-string  $table
     * @return Closure(User): ?Builder
     */
    private function ofProject(string $table, bool $finance = false): Closure
    {
        return fn (User $user) => ValidationRoles::canViewProjects($user) && (! $finance || $user->can('access-finance'))
            ? DB::table($table.' as x')->join('pm_projects as j', 'j.id', '=', 'x.project_id')->whereNull('j.deleted_at')->whereNull('x.deleted_at')
            : null;
    }

    /** @return array<string, Source> */
    private function trialSources(): array
    {
        return [
            'trials' => ['query' => $this->dataset('trials'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'status' => 'h.progress_status', 'fg_code' => 'h.finish_good_code',
                'packaging_type' => 'h.product_type', 'category' => 'h.validation_category', 'risk' => 'h.risk_level', 'scope' => 'h.validation_scope',
                'machine' => 'h.machine_used', 'batch' => 'h.batch_number', 'bulk_code' => 'h.bulk_code', 'qty' => 'h.estimate_qty',
                'reason' => 'h.reason', 'bom' => 'h.bom', 'comment' => 'h.approval_comment', 'trial_date' => 'h.validation_date',
            ], 'values' => ['status' => ['trials_header', 'progress_status'], 'risk' => ['trials_header', 'risk_level']], 'order' => 'h.created_at', 'trial' => 'h.id'],
            'trial_parameters' => ['query' => $this->dataset('trial_parameters'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'parameter' => 'p.parameter_name', 'decision' => 'r.decision',
                'result' => 'r.result_value', 'remark' => 'r.remark', 'specification' => 'p.specification', 'packaging_type' => 'h.product_type',
            ], 'values' => ['decision' => ['trials_results', 'decision']], 'order' => 'h.created_at', 'trial' => 'h.id'],
            'trial_reviews' => ['query' => $this->dataset('reviews'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'department' => 'v.department', 'status' => 'v.status',
                'comment' => 'v.comment', 'review_date' => 'v.reviewed_at',
            ], 'values' => ['status' => ['trials_review', 'status']], 'order' => 'h.created_at', 'trial' => 'h.id'],
            // One line per trial and section: single samples mean nothing on their own.
            'trial_weighings' => ['query' => fn (User $user) => DB::query()->fromSub(
                $this->ofTrial('trials_weighing')($user)->where('x.is_skipped', 0)->whereNotNull('x.weight_value')
                    ->groupBy('h.id', 'h.trial_code', 'h.product_name', 'x.section')
                    ->selectRaw('h.id, h.trial_code, h.product_name, x.section, COUNT(*) as samples, ROUND(AVG(x.weight_value), 3) as average, MIN(x.weight_value) as lowest, MAX(x.weight_value) as highest'),
                'w'), 'columns' => [
                    'trial_code' => 'w.trial_code', 'product' => 'w.product_name', 'section' => 'w.section', 'samples' => 'w.samples',
                    'average_weight' => 'w.average', 'lowest_weight' => 'w.lowest', 'highest_weight' => 'w.highest',
                ], 'values' => ['section' => ['trials_weighing', 'section']], 'order' => 'w.id', 'trial' => 'w.id'],
            'line_configurations' => ['query' => $this->ofTrial('trial_line_configuration_reports'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'customer' => 'x.client_name', 'report_date' => 'x.report_date',
                'total_qty' => 'x.total_qty', 'setting_qty' => 'x.setting_qty', 'pass_qty' => 'x.pass_qty', 'ng_qty' => 'x.ng_qty',
                'capacity' => 'x.capacity_label', 'opinion' => 'x.opinion', 'return_reason' => 'x.return_reason',
            ], 'order' => 'x.id', 'trial' => 'h.id'],
            'trial_schedules' => ['query' => $this->ofTrial('vd_trial_validation_dates'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'scope' => 'x.scope', 'trial_date' => 'x.trial_date',
                'pm_date' => 'x.pm_date', 'note' => 'x.note',
            ], 'order' => 'x.id', 'trial' => 'h.id'],
            'trial_readiness' => ['query' => $this->ofTrial('vd_trial_meta'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'pm_date' => 'x.pm_ready_date', 'bulk_date' => 'x.bulk_ready_date',
                'recommended_line' => 'x.recommendation_line',
            ], 'order' => 'x.id', 'trial' => 'h.id'],
            'client_decisions' => ['query' => $this->ofTrial('vd_trial_client_decisions'), 'columns' => [
                'trial_code' => 'h.trial_code', 'product' => 'h.product_name', 'decision' => 'x.decision', 'note' => 'x.note', 'date' => 'x.decided_at',
            ], 'order' => 'x.id', 'trial' => 'h.id'],
            'mixings' => ['query' => $this->dataset('mixings'), 'columns' => [
                'mixing_code' => 'm.mixing_code', 'product' => 'm.product_name', 'status' => 'm.progress_status', 'mixing_type' => 'm.mixing_type',
                'risk' => 'm.risk_level', 'batch' => 'm.batch_no', 'batch_size' => 'm.batch_size_kg', 'machine' => 'm.mixing_machine',
                'date' => 'm.mixing_date', 'batch_record' => 'm.batch_record_no', 'result' => 'm.first_batch_result', 'purpose' => 'm.objective',
                'note' => 'm.revision_summary',
            ], 'values' => ['status' => ['vd_mixings', 'progress_status'], 'mixing_type' => ['vd_mixings', 'mixing_type']], 'order' => 'm.created_at', 'link' => 'mixings.index'],
        ];
    }

    /** @return array<string, Source> */
    private function validationSources(): array
    {
        // Draft and in-review IMs belong to QA only (ImRevisionPolicy::view).
        $im = fn (User $user, Builder $q) => $q->when(! ValidationRoles::isQa($user), fn (Builder $w) => $w->whereIn('i.status', ['Effective', 'Superseded']));

        return [
            'assessments' => ['query' => $this->dataset('assessments'), 'columns' => [
                'product' => 'a.product_name', 'customer' => 'a.client', 'brand' => 'a.brand', 'sales_month' => 'a.sales_month', 'risk' => 'a.risk_level',
                'packaging_type' => 'a.packaging_type', 'machine' => 'a.recommended_machine', 'qco_no' => 'a.qco_no', 'qty' => 'a.qty_po',
                'receive_date' => 'a.receive_date', 'pm_date' => 'a.pm_received_date', 'bulk_date' => 'a.bulk_received_date',
                'meeting_date' => 'a.validation_meeting_date', 'note' => 'a.notes',
            ], 'values' => ['risk' => ['vd_assessments', 'risk_level']], 'order' => 'a.id', 'link' => 'validation.assessments.index'],
            'journeys' => ['query' => fn (User $user) => DB::table('vd_cases as c')->whereNull('c.deleted_at'), 'columns' => [
                'journey_no' => 'c.journey_no', 'case_no' => 'c.case_no', 'product' => 'c.product_name', 'journey_type' => 'c.case_type',
                'note' => 'c.notes', 'date' => 'c.created_at',
            ], 'order' => 'c.id', 'link' => 'journey.index'],
            'validation_plans' => ['query' => fn (User $user) => $this->ofCase('vd_validation_plans')($user)->whereNull('x.deleted_at'), 'columns' => [
                'week' => 'x.week_start', 'product' => 'x.product_name', 'status' => 'x.status', 'journey_no' => 'c.journey_no', 'case_no' => 'c.case_no',
                'note' => 'x.notes', 'ppic_note' => 'x.ppic_note', 'reason' => 'x.carry_reason',
            ], 'order' => 'x.week_start', 'link' => 'validation.plans.index'],
            'risk_assessments' => ['query' => fn (User $user) => $this->ofCase('vd_risk_assessments')($user)
                ->leftJoin('vd_risk_assessment_depts as d', 'd.risk_assessment_id', '=', 'x.id'), 'columns' => [
                    'journey_no' => 'c.journey_no', 'product' => 'c.product_name', 'department' => 'd.dept', 'risk' => 'd.risk', 'description' => 'd.description',
                    'recommendation' => 'd.trial_recommendation', 'similar_product' => 'd.existing_sku', 'status' => 'x.status', 'final_risk' => 'x.final_risk',
                    'scope' => 'x.final_trial_scope', 'note' => 'x.final_note',
                ], 'order' => 'x.id', 'link' => 'journey.index'],
            'journey_comments' => ['query' => $this->ofCase('vd_journey_comments'), 'columns' => [
                'journey_no' => 'c.journey_no', 'product' => 'c.product_name', 'department' => 'x.author_dept', 'comment' => 'x.body', 'date' => 'x.created_at',
            ], 'order' => 'x.id', 'link' => 'journey.index'],
            'feedback_loops' => ['query' => fn (User $user) => $this->ofCase('vd_feedback_loops')($user)->whereNull('x.deleted_at'), 'columns' => [
                'journey_no' => 'c.journey_no', 'product' => 'c.product_name', 'fg_code' => 'x.fg_code', 'status' => 'x.status', 'trigger' => 'x.trigger_type',
                'batch' => 'x.ipc_batch_no', 'reason' => 'x.trigger_note', 'note' => 'x.close_note',
            ], 'order' => 'x.id', 'link' => 'journey.index'],
            'qco_numbers' => ['query' => fn (User $user) => DB::table('vd_qco_numbers as q'), 'columns' => [
                'qco_no' => 'q.number', 'product' => 'q.product_name', 'customer' => 'q.client', 'brand' => 'q.brand', 'sales_month' => 'q.sales_month',
                'qty' => 'q.qty_po', 'status' => 'q.status', 'note' => 'q.notes', 'reason' => 'q.void_reason',
            ], 'order' => 'q.id', 'link' => 'validation.qco.index'],
            'im_numbers' => ['query' => fn (User $user) => DB::table('vd_im_numbers as n'), 'columns' => [
                'im_no' => 'n.number', 'customer' => 'n.customer', 'brand' => 'n.brand', 'status' => 'n.status', 'fg_code' => 'n.fg_codes',
                'line' => 'n.line_machine', 'date' => 'n.issue_date', 'reason' => 'n.revision_reason', 'replaces' => 'n.replaces_number',
            ], 'order' => 'n.id', 'link' => 'validation.im.index'],
            'im_documents' => ['query' => fn (User $user) => $im($user, DB::table('vd_im_revisions as i')->join('vd_im_masters as s', 's.id', '=', 'i.master_id')), 'columns' => [
                'im_no' => 'i.im_number', 'fg_code' => 's.fg_code', 'product' => 's.product_name', 'status' => 'i.status', 'customer' => 'i.customer', 'brand' => 'i.brand',
                'line' => 'i.line_label', 'effective_date' => 'i.effective_from', 'description' => 'i.description', 'appearance' => 'i.appearance', 'reason' => 'i.revision_reason',
            ], 'values' => ['status' => ['vd_im_revisions', 'status']], 'order' => 'i.id', 'link' => 'validation.im-masters.index'],
            'im_parameters' => ['query' => fn (User $user) => $im($user, DB::table('vd_im_parameters as x')
                ->join('vd_im_revisions as i', 'i.id', '=', 'x.revision_id')->join('vd_im_masters as s', 's.id', '=', 'i.master_id')), 'columns' => [
                    'im_no' => 'i.im_number', 'fg_code' => 's.fg_code', 'product' => 's.product_name', 'section' => 'x.section', 'parameter' => 'x.name',
                    'specification' => 'x.specification', 'lowest' => 'x.value_min', 'highest' => 'x.value_max', 'unit' => 'x.unit',
                    'frequency' => 'x.frequency', 'description' => 'x.description', 'status' => 'i.status',
                ], 'order' => 'i.id', 'link' => 'validation.im-masters.index'],
            'ipc_batches' => ['query' => $this->dataset('ipc_batches'), 'columns' => [
                'batch' => 'b.no_batch', 'product' => 'p.product_name', 'fg_code' => 'p.fg_code', 'line' => 'l.name', 'stage' => 'b.current_stage', 'date' => 'b.created_at',
            ], 'order' => 'b.id'],
        ];
    }

    /** @return array<string, Source> */
    private function projectSources(): array
    {
        $visibleToolings = fn (User $user) => Tooling::query()->visibleTo($user)->select('id')->toBase();
        $orders = fn (User $user) => $this->ofProject('pm_purchase_orders', true)($user);

        return [
            'toolings' => ['query' => $this->dataset('toolings'), 'columns' => [
                'product' => 't.product_name', 'status' => 't.status', 'customer' => 't.client_name', 'customer_code' => 't.client_code',
                'brand' => 't.brand', 'npd_no' => 't.npd_no', 'packaging_type' => 't.packaging_type', 'risk' => 't.risk_level', 'need_invest' => 't.need_invest',
                'invest_note' => 't.need_invest_note', 'machine' => 't.recommended_machine', 'dimension' => 't.dimension_packaging', 'material' => 't.material_packaging',
                'bom' => 't.bom_primary', 'qty' => 't.quantity_po', 'launch_date' => 't.launch_date', 'due_date' => 't.due_date', 'formula' => 't.formula_info',
                'volume' => 't.volume_suggest', 'note' => 't.production_note', 'reason' => 't.status_reason', 'tooling_code' => 't.doc_code',
            ], 'values' => ['status' => ['pm_toolings', 'status'], 'need_invest' => ['pm_toolings', 'need_invest'], 'risk' => ['pm_toolings', 'risk_level']], 'order' => 't.request_date', 'link' => 'projects.toolings.index'],
            'tooling_items' => ['query' => fn (User $user) => DB::table('pm_tooling_items as x')->join('pm_toolings as t', 't.id', '=', 'x.tooling_id')
                ->whereNull('t.deleted_at')->whereIn('t.id', $visibleToolings($user)), 'columns' => [
                    'product' => 't.product_name', 'tool' => 'x.tool', 'actual' => 'x.actual', 'status' => 'x.status',
                ], 'values' => ['status' => ['pm_tooling_items', 'status']], 'order' => 'x.id', 'link' => 'projects.toolings.index'],
            'improvements' => ['query' => $this->dataset('improvements'), 'columns' => [
                'title' => 'i.title', 'status' => 'i.status', 'department' => 'i.department', 'issue' => 'i.issue', 'background' => 'i.background',
                'purpose' => 'i.purpose', 'target' => 'i.goals', 'saving' => 'i.saving_mp', 'decision' => 'i.decision', 'feedback' => 'i.pi_feedback',
                'after_condition' => 'i.after_condition', 'result' => 'i.after_result', 'date' => 'i.submitted_at',
            ], 'values' => ['status' => ['pm_improvements', 'status']], 'order' => 'i.submitted_at', 'link' => 'projects.improvements.index'],
            'projects' => ['query' => $this->dataset('projects'), 'columns' => [
                'project_code' => 'j.code', 'project' => 'j.name', 'status' => 'j.status', 'category' => 'j.category', 'priority' => 'j.priority', 'area' => 'j.area',
                'progress' => 'j.progress', 'start_date' => 'j.start_date', 'end_date' => 'j.end_date', 'description' => 'j.description',
            ], 'values' => ['status' => ['pm_projects', 'status'], 'category' => ['pm_projects', 'category']], 'order' => 'j.id', 'link' => 'projects.index'],
            'project_stages' => ['query' => $this->ofProject('pm_stages'), 'columns' => [
                'project_code' => 'j.code', 'project' => 'j.name', 'stage' => 'x.name', 'status' => 'x.status', 'progress' => 'x.progress',
                'start_date' => 'x.plan_start', 'end_date' => 'x.plan_end', 'actual_start' => 'x.actual_start', 'actual_end' => 'x.actual_end', 'note' => 'x.note',
            ], 'values' => ['status' => ['pm_stages', 'status']], 'order' => 'x.id', 'link' => 'projects.index'],
            'project_milestones' => ['query' => $this->ofProject('pm_milestones'), 'columns' => [
                'project_code' => 'j.code', 'project' => 'j.name', 'title' => 'x.name', 'status' => 'x.status', 'due_date' => 'x.due_date', 'note' => 'x.note',
            ], 'order' => 'x.id', 'link' => 'projects.index'],
            'quotations' => ['query' => $this->ofProject('pm_quotations', true), 'columns' => [
                'quotation_no' => 'x.quotation_no', 'vendor' => 'x.vendor_name', 'project' => 'j.name', 'amount' => 'x.amount', 'currency' => 'x.currency',
                'status' => 'x.status', 'date' => 'x.quotation_date', 'valid_until' => 'x.valid_until', 'note' => 'x.note',
            ], 'values' => ['status' => ['pm_quotations', 'status']], 'order' => 'x.id', 'link' => 'projects.quotations.index'],
            'purchase_orders' => ['query' => $orders, 'columns' => [
                'po_no' => 'x.po_no', 'vendor' => 'x.vendor_name', 'project' => 'j.name', 'date' => 'x.po_date', 'title' => 'x.subject', 'currency' => 'x.currency',
                'terms' => 'x.terms', 'delivery' => 'x.delivery', 'lead_time' => 'x.lead_time', 'quotation_no' => 'x.quotation_no', 'note' => 'x.note',
            ], 'order' => 'x.id', 'link' => 'projects.purchase-orders.index'],
            'purchase_order_items' => ['query' => fn (User $user) => $orders($user)
                ?->join('pm_purchase_order_items as o', 'o.purchase_order_id', '=', 'x.id')->whereNull('o.deleted_at'), 'columns' => [
                    'po_no' => 'x.po_no', 'vendor' => 'x.vendor_name', 'description' => 'o.description', 'qty' => 'o.qty', 'unit' => 'o.unit', 'price' => 'o.unit_price',
                    'currency' => 'x.currency', 'due_date' => 'o.due_date', 'project' => 'j.name',
                ], 'order' => 'x.id', 'link' => 'projects.purchase-orders.index'],
            'vendors' => ['query' => fn (User $user) => $user->can('access-finance') ? DB::table('pm_vendor_contacts as x') : null, 'columns' => [
                'vendor' => 'x.name', 'address' => 'x.address',
            ], 'order' => 'x.id', 'link' => 'projects.vendors.index'],
        ];
    }

    /** @return array<string, Source> */
    private function masterSources(): array
    {
        $machines = fn (User $user, Builder $q) => $user->can('manage-machines') ? $q : null;

        return [
            'finished_goods' => ['query' => fn (User $user) => DB::table('md_finished_goods as f')->whereNull('f.deleted_at'), 'columns' => [
                'fg_code' => 'f.fg_code', 'product' => 'f.name', 'product_type' => 'f.product_type', 'item_type' => 'f.ierp_item_type', 'ierp_status' => 'f.ierp_status',
            ], 'order' => 'f.id', 'link' => 'master-data.index'],
            'bulks' => ['query' => fn (User $user) => DB::table('md_bulks as b')->whereNull('b.deleted_at'), 'columns' => [
                'bulk_code' => 'b.bulk_code', 'bulk_name' => 'b.name', 'item_type' => 'b.ierp_item_type', 'ierp_status' => 'b.ierp_status',
            ], 'order' => 'b.id', 'link' => 'master-data.index'],
            'packaging_materials' => ['query' => fn (User $user) => DB::table('md_packaging_materials as p')->whereNull('p.deleted_at'), 'columns' => [
                'pm_code' => 'p.pm_code', 'pm_name' => 'p.name', 'pm_type' => 'p.pm_type', 'supplier' => 'p.supplier', 'unit' => 'p.uom',
                'description' => 'p.description', 'item_type' => 'p.ierp_item_type', 'ierp_status' => 'p.ierp_status',
            ], 'order' => 'p.id', 'link' => 'master-data.index'],
            'fg_bulks' => ['query' => fn (User $user) => DB::table('md_fg_bulks as x')->leftJoin('md_finished_goods as f', 'f.fg_code', '=', 'x.fg_code')
                ->leftJoin('md_bulks as b', 'b.bulk_code', '=', 'x.bulk_code'), 'columns' => [
                    'fg_code' => 'x.fg_code', 'product' => 'f.name', 'bulk_code' => 'x.bulk_code', 'bulk_name' => 'b.name',
                ], 'order' => 'x.id', 'link' => 'master-data.index'],
            'fg_packaging_materials' => ['query' => fn (User $user) => DB::table('md_fg_packaging_materials as x')->leftJoin('md_finished_goods as f', 'f.fg_code', '=', 'x.fg_code')
                ->leftJoin('md_packaging_materials as p', 'p.pm_code', '=', 'x.pm_code'), 'columns' => [
                    'fg_code' => 'x.fg_code', 'product' => 'f.name', 'pm_code' => 'x.pm_code', 'pm_name' => 'p.name', 'supplier' => 'p.supplier',
                ], 'order' => 'x.id', 'link' => 'master-data.index'],
            // The two iERP kinds shown as read-only tabs: 2 = WIP, 6 = raw material.
            'ierp_items' => ['query' => fn (User $user) => DB::table('md_ierp_items as r')->whereIn('r.supply_type', ['2', '6']), 'columns' => [
                'item_code' => 'r.item_code', 'item_name' => 'r.name', 'unit' => 'r.unit', 'ierp_status' => 'r.status',
            ], 'order' => 'r.id', 'link' => 'master-data.index'],
            'customers' => ['query' => fn (User $user) => DB::table('md_customers as c')->where('c.is_active', 1), 'columns' => [
                'customer' => 'c.name', 'customer_code' => 'c.code', 'client_code' => 'c.customer_code', 'category' => 'c.category',
            ], 'order' => 'c.id', 'link' => 'master-data.customers.index'],
            'brands' => ['query' => fn (User $user) => DB::table('md_brands as b')->join('md_customers as c', 'c.id', '=', 'b.customer_id')
                ->where('b.is_active', 1)->where('c.is_active', 1), 'columns' => [
                    'brand' => 'b.name', 'customer' => 'c.name', 'customer_code' => 'c.code',
                ], 'order' => 'b.id', 'link' => 'master-data.customers.index'],
            'machine_lines' => ['query' => fn (User $user) => $machines($user, DB::table('mc_lines as l')->whereNull('l.deleted_at')), 'columns' => [
                'line_code' => 'l.line_code', 'line' => 'l.name', 'category' => 'l.category', 'line_type' => 'l.line_type', 'status' => 'l.status',
                'building' => 'l.building', 'floor' => 'l.floor', 'area' => 'l.area', 'products' => 'l.products', 'capacity' => 'l.rated_capacity',
                'unit' => 'l.capacity_unit', 'pack_format' => 'l.pack_format', 'automation' => 'l.automation_level', 'manpower' => 'l.manpower', 'remark' => 'l.remarks',
            ], 'values' => ['status' => ['mc_lines', 'status'], 'category' => ['mc_lines', 'category']], 'order' => 'l.id', 'link' => 'admin.machines.index'],
            'machine_equipment' => ['query' => fn (User $user) => $machines($user, DB::table('mc_equipment as e')->leftJoin('mc_lines as l', 'l.id', '=', 'e.line_id')
                ->whereNull('e.deleted_at')), 'columns' => [
                    'equipment_code' => 'e.equipment_code', 'equipment' => 'e.name', 'equipment_type' => 'e.equipment_type', 'line_code' => 'l.line_code', 'line' => 'l.name',
                    'manufacturer' => 'e.manufacturer', 'model' => 'e.model', 'serial_no' => 'e.serial_no', 'year' => 'e.year_made', 'country' => 'e.country',
                    'capacity' => 'e.rated_capacity', 'unit' => 'e.capacity_unit', 'heads' => 'e.heads', 'power' => 'e.power_kw', 'voltage' => 'e.voltage',
                    'condition' => 'e.condition', 'dimension' => 'e.dimension', 'remark' => 'e.remarks',
                ], 'values' => ['condition' => ['mc_equipment', 'condition']], 'order' => 'e.id', 'link' => 'admin.machines.index'],
            'validation_parameters' => ['query' => fn (User $user) => $user->can('manage-parameters')
                ? DB::table('validation_parameters as v')->where('v.is_active', 1)->whereNull('v.deleted_at') : null, 'columns' => [
                    'packaging_type' => 'v.product_type', 'parameter' => 'v.parameter_name', 'specification' => 'v.specification',
                ], 'order' => 'v.id', 'link' => 'admin.parameters.index'],
        ];
    }
}
