<?php

namespace App\Actions\Validation;

use App\Models\ActivityLog;
use App\Models\MdFinishedGood;
use App\Models\Product;
use App\Models\User;
use App\Models\ValidationAssessment;
use App\Models\ValidationAssessmentExtra;
use App\Models\ValidationAssessmentItem;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\MasterData\FgProductMirror;
use App\Services\Validation\CaseNumbering;
use App\Services\Validation\CaseTrialDateSync;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saves a Validation Assessment. A new Assessment MAKES the Case (number from
 * CaseNumbering, source `assessment`): the Case is the parent every later
 * document points to. Editing keeps the Case number; the Case product follows
 * the Assessment only while no trial is linked to the Case yet.
 */
class SaveValidationAssessment
{
    public function __construct(
        private readonly CaseNumbering $numbering,
        private readonly CaseTrialDateSync $dates,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function __invoke(?ValidationAssessment $assessment, array $data, User $user): ValidationAssessment
    {
        return DB::transaction(function () use ($assessment, $data, $user) {
            $fg = ! empty($data['fg_code']) ? MdFinishedGood::query()->where('fg_code', $data['fg_code'])->first() : null;

            // An existing product wins (explicit pick, else the one carrying the chosen FG code).
            $product = ! empty($data['product_id'])
                ? Product::query()->where('id', $data['product_id'])->first()
                : ($fg === null ? null : FgProductMirror::ensure($fg));

            $skuName = trim((string) ($data['sku_name'] ?? $data['product_name'] ?? ''));

            $attributes = [
                'product_id' => $product?->id,
                'product_name' => $product === null ? ($skuName !== '' ? $skuName : (string) $fg?->name) : $product->product_name,
                'receive_date' => $data['receive_date'] ?? null,
                'sales_date' => ! empty($data['sales_date']) ? $data['sales_date'] : null,
                // The month stays in sync with the date so old filters / KPIs keep working.
                'sales_month' => ! empty($data['sales_date']) ? substr((string) $data['sales_date'], 0, 7) : ($data['sales_month'] ?? null),
                'qty_po' => $this->qtyNumber($data),
                'packaging_type' => trim((string) ($data['packaging_type'] ?? '')),
                'validation_scope' => array_values($data['validation_scope'] ?? []),
                'recommended_machine' => trim((string) ($data['recommended_machine'] ?? '')),
                'risk_level' => $data['risk_level'],
                'notes' => $data['notes'] ?? null,
            ];

            // The form no longer asks Customer / Brand: keep stored values unless sent.
            if ($assessment === null || array_key_exists('client', $data)) {
                $attributes['client'] = trim((string) ($data['client'] ?? ''));
            }
            if (array_key_exists('brand', $data)) {
                $attributes['brand'] = trim((string) $data['brand']) ?: null;
            }

            if (array_key_exists('validation_meeting_date', $data)) {
                $attributes['validation_meeting_date'] = $data['validation_meeting_date'] ?: null;
            }

            // Piloting #8: manual QCO number / link, only when the caller sent them.
            foreach (['qco_no', 'qco_link'] as $qcoKey) {
                if (array_key_exists($qcoKey, $data)) {
                    $attributes[$qcoKey] = trim((string) $data[$qcoKey]);
                }
            }

            // Piloting #8: only touch the received dates when the caller sent them,
            // so a re-run of the IN sheet import never wipes dates typed later.
            if (array_key_exists('pm_received_date', $data)) {
                $attributes['pm_received_date'] = $data['pm_received_date'] ?: null;
            }
            if (array_key_exists('bulk_received_date', $data) || array_key_exists('bulk_na', $data)) {
                $bulkNa = (bool) ($data['bulk_na'] ?? false);
                $attributes['bulk_na'] = $bulkNa;
                $attributes['bulk_received_date'] = $bulkNa ? null : (($data['bulk_received_date'] ?? null) ?: null);
            }

            if ($assessment === null && ($data['case_id'] ?? null) !== null) {
                // Complete an existing Case (made by the backfill from older trials): the number stays.
                $case = ValidationCase::query()->whereNull('deleted_at')->where('id', (int) $data['case_id'])->firstOrFail();

                $assessment = ValidationAssessment::create($attributes + [
                    'case_id' => $case->id,
                    'created_by_user_id' => $user->id,
                    'created_by_name' => $user->name,
                ]);

                $this->saveExtras($assessment, $data, $skuName);
                $this->dates->fromAssessment($assessment);
                $this->log($user, 'CREATE', $assessment, null, ['case_no' => $case->case_no, 'completed_existing_case' => true]);

                return $assessment;
            }

            if ($assessment === null) {
                $period = ($attributes['receive_date'] !== null ? Carbon::parse($attributes['receive_date']) : Carbon::now())->format('ym');

                $case = $this->numbering->create(
                    $data['case_type'],
                    $period,
                    $attributes['product_id'],
                    $attributes['product_name'],
                    'assessment',
                    $user->id,
                );

                $assessment = ValidationAssessment::create($attributes + [
                    'case_id' => $case->id,
                    'created_by_user_id' => $user->id,
                    'created_by_name' => $user->name,
                ]);

                $this->saveExtras($assessment, $data, $skuName);
                $this->log($user, 'CREATE', $assessment, null, ['case_no' => $case->case_no]);

                return $assessment;
            }

            $old = $assessment->only(['product_name', 'client', 'risk_level', 'recommended_machine']);
            $assessment->fill($attributes)->save();
            $this->saveExtras($assessment, $data, $skuName);

            $case = $assessment->case;
            $hasTrials = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'trial')->exists();
            if (! $hasTrials) {
                $case->product_id = $attributes['product_id'];
                $case->product_name = $attributes['product_name'];
                $case->save();
            }

            $this->dates->fromAssessment($assessment);
            $this->log($user, 'UPDATE', $assessment, $old, $assessment->only(array_keys($old)));

            return $assessment;
        });
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>  $new
     */
    private function log(User $user, string $action, ValidationAssessment $assessment, ?array $old, array $new): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'VALIDATION_ASSESSMENT',
            'record_id' => (string) $assessment->id,
            'record_label' => $assessment->case->case_no ?? ('#'.$assessment->id),
            'old_data' => $old === null ? null : json_encode($old),
            'new_data' => json_encode($new),
        ]);
    }

    /**
     * FG code, SKU name, PM codes and Bulk codes live in side tables so
     * vd_assessments stays as shipped.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveExtras(ValidationAssessment $assessment, array $data, string $skuName): void
    {
        $extra = ['fg_code' => ! empty($data['fg_code']) ? (string) $data['fg_code'] : null, 'sku_name' => $skuName];
        if (array_key_exists('qty_po_text', $data) && Schema::hasColumn('vd_assessment_extras', 'qty_po_text')) {
            $extra['qty_po_text'] = trim((string) $data['qty_po_text']) ?: null;
        }

        ValidationAssessmentExtra::query()->updateOrCreate(['assessment_id' => $assessment->id], $extra);

        foreach (['pm' => 'pm_codes', 'bulk' => 'bulk_codes'] as $kind => $field) {
            $codes = array_values(array_unique(array_filter(array_map('trim', (array) ($data[$field] ?? [])))));

            ValidationAssessmentItem::query()->where('assessment_id', $assessment->id)->where('kind', $kind)->whereNotIn('code', $codes)->delete();

            foreach ($codes as $code) {
                ValidationAssessmentItem::query()->firstOrCreate(['assessment_id' => $assessment->id, 'kind' => $kind, 'code' => $code]);
            }
        }
    }

    /**
     * Piloting #5: the free-text PO quantity ("5,000/sku") keeps the old number
     * column filled when it starts with a number (thousand separators dropped);
     * anything else leaves it NULL. Without a text, the plain qty_po is used.
     *
     * @param  array<string, mixed>  $data
     */
    private function qtyNumber(array $data): ?int
    {
        $text = trim((string) ($data['qty_po_text'] ?? ''));
        if ($text !== '') {
            if (preg_match('/^\d{1,3}(?:[.,\s]\d{3})+(?!\d)|^\d+/', $text, $m) !== 1) {
                return null;
            }

            return (int) preg_replace('/\D/', '', $m[0]);
        }

        return isset($data['qty_po']) && $data['qty_po'] !== '' ? (int) $data['qty_po'] : null;
    }
}
