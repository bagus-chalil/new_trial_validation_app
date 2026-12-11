<?php

namespace App\Actions\Validation;

use App\Models\ActivityLog;
use App\Models\MdFinishedGood;
use App\Models\QcoForm;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Models\ValidationCase;
use App\Services\MasterData\FgProductMirror;
use App\Support\QcoFormTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Saves the QCO form (NPD). A new form STARTS the Product Journey: it issues
 * the next QCO number, creates the Assessment + Case (the same action the
 * Assessment dialog uses), links the number to the Case and opens the Risk
 * Assessment. Anything the master does not have (FG, customer, brand) stays
 * as typed text, like an IM number can be recorded before its master exists.
 *
 * The Assessment keeps a provisional Medium risk and no trial scope: PIE
 * confirms both in the Risk Assessment. Editing the form later changes the
 * form only; the Assessment has its own page.
 */
class SaveQcoForm
{
    public function __construct(
        private readonly IssueQcoNumber $issue,
        private readonly SaveValidationAssessment $assessments,
        private readonly LinkCaseNumber $link,
        private readonly RiskAssessmentWorkflow $risk,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function __invoke(?QcoForm $form, array $data, User $user): QcoForm
    {
        return DB::transaction(function () use ($form, $data, $user) {
            $attributes = $this->attributes($data);

            if ($form !== null) {
                $form->fill($attributes)->save();
                $this->syncFgToCase($form);
                $this->log($user, 'UPDATE', $form);

                return $form;
            }

            $qco = $this->issue->issue([
                'product_name' => $attributes['product_name'],
                'client' => $attributes['client_name'],
                'brand' => $attributes['brand'],
                'qty_po' => $this->leadingNumber($attributes['order_qty']),
                'notes' => 'QCO form',
            ], $user);

            $assessment = ($this->assessments)(null, [
                'case_type' => 'NPD',
                'fg_code' => $attributes['fg_code'],
                'sku_name' => $attributes['product_name'],
                'receive_date' => $attributes['issue_date'],
                'client' => $attributes['client_name'],
                'brand' => $attributes['brand'],
                'qty_po_text' => $attributes['order_qty'],
                'packaging_type' => $attributes['packaging_type'],
                'validation_scope' => [],
                'risk_level' => 'Medium',
                'qco_no' => $qco->number,
                'qco_link' => '',
                'notes' => null,
            ], $user);
            /** @var ValidationAssessment $assessment */
            $case = $assessment->case;

            $this->link->link($case, $qco, $user);
            $this->risk->start($case, $user);

            $form = QcoForm::create($attributes + [
                'case_id' => $case->id,
                'qco_number' => $qco->number,
                'created_by_user_id' => $user->id,
                'created_by_name' => $user->name,
            ]);

            $this->log($user, 'CREATE', $form);

            return $form;
        });
    }

    /**
     * An FG picked while editing the form (the form was first saved without one)
     * must reach the Case, or the Journey header and "Create Trial from Case"
     * keep showing no product. Only fills a Case that has no product yet: one
     * that already has a product may have trials on it, so it is never replaced.
     */
    private function syncFgToCase(QcoForm $form): void
    {
        $code = trim((string) $form->fg_code);
        $case = $form->case_id ? ValidationCase::query()->find($form->case_id) : null;
        if ($code === '' || $case === null || $case->product_id !== null) {
            return;
        }

        $fg = MdFinishedGood::query()->where('fg_code', $code)->first();
        $product = $fg === null ? null : FgProductMirror::ensure($fg);
        if ($product === null) {
            return;
        }

        $case->product_id = $product->id;
        $case->product_name = $product->product_name;
        $case->save();

        ValidationAssessment::query()
            ->where('case_id', $case->id)
            ->whereNull('product_id')
            ->update(['product_id' => $product->id, 'product_name' => $product->product_name]);

        $assessmentId = ValidationAssessment::query()->where('case_id', $case->id)->value('id');
        if ($assessmentId !== null) {
            ValidationAssessmentExtra::query()
                ->where('assessment_id', $assessmentId)
                ->whereNull('fg_code')
                ->update(['fg_code' => $code]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $text = fn (string $key): string => trim((string) ($data[$key] ?? ''));

        $blocks = QcoFormTemplate::blocks([
            'pm_items' => $data['pm_items'] ?? null,
            'certifications' => $this->rows($data['certifications'] ?? []),
            'validation_stage' => $this->rows($data['validation_stage'] ?? []),
            'manufacturing_stage' => $this->rows($data['manufacturing_stage'] ?? []),
            'category' => $data['category'] ?? [],
            'approvals' => $this->rows($data['approvals'] ?? []),
            'final_status' => $this->rows($data['final_status'] ?? []),
        ]);
        $blocks['pm_items'] = $this->cleanPm($blocks['pm_items']);

        return [
            'type_of_order' => $text('type_of_order') ?: 'BSTS',
            'issue_date' => $data['issue_date'] ?? null,
            'mkt_staff_name' => $text('mkt_staff_name'),
            'mkt_staff_email' => $text('mkt_staff_email'),
            'team_leader_name' => $text('team_leader_name'),
            'team_leader_email' => $text('team_leader_email'),
            'client_name' => $text('client_name'),
            'client_code' => $text('client_code'),
            'pic_name' => $text('pic_name'),
            'client_phone' => $text('client_phone'),
            'client_email' => $text('client_email'),
            'business_type' => $text('business_type'),
            'brand' => $text('brand'),
            'product_name' => $text('product_name'),
            'fg_code' => $text('fg_code') ?: null,
            'product_type' => $text('product_type'),
            'packaging_type' => $text('packaging_type'),
            'netto_weight' => $text('netto_weight'),
            'order_qty' => $text('order_qty'),
            'yearly_forecast' => $text('yearly_forecast'),
            'target_launching' => $data['target_launching'] ?? null,
            'destination' => $text('destination'),
            'monthly_closing' => $data['monthly_closing'] ?? null,
            'notes' => $text('notes') ?: null,
        ] + $blocks;
    }

    /**
     * The client posts rows keyed by their template key; the template merge
     * wants a list of rows that carry `key`.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $rows): array
    {
        $out = [];
        foreach ((array) $rows as $key => $row) {
            if (is_array($row)) {
                $out[] = ['key' => $row['key'] ?? $key] + $row;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $pm
     * @return array<string, list<array<string, string>>>
     */
    private function cleanPm(array $pm): array
    {
        $clean = [];
        foreach (array_keys(QcoFormTemplate::PM_SECTIONS) as $section) {
            $clean[$section] = [];
            foreach ($pm[$section] ?? [] as $row) {
                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $clean[$section][] = [
                    'name' => $name,
                    'source' => in_array($row['source'] ?? '', QcoFormTemplate::SOURCES, true) ? $row['source'] : '',
                    'risk' => in_array($row['risk'] ?? '', QcoFormTemplate::RISKS, true) ? $row['risk'] : '',
                    'note' => trim((string) ($row['note'] ?? '')),
                ];
            }
        }

        return $clean;
    }

    private function leadingNumber(string $text): ?int
    {
        return preg_match('/^\d{1,3}(?:[.,\s]\d{3})+(?!\d)|^\d+/', $text, $m) === 1 ? (int) preg_replace('/\D/', '', $m[0]) : null;
    }

    private function log(User $user, string $action, QcoForm $form): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'QCO_FORM',
            'record_id' => (string) $form->id,
            'record_label' => $form->qco_number,
            'old_data' => null,
            'new_data' => json_encode(['product_name' => $form->product_name, 'client_name' => $form->client_name]),
        ]);
    }
}
