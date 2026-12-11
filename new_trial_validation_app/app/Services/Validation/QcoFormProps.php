<?php

namespace App\Services\Validation;

use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\MdPackagingMaterial;
use App\Models\QcoForm;
use App\Services\MasterData\CustomerCatalog;
use App\Support\QcoFormTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Props of the QCO form, shared by the standalone page (new form) and the
 * Journey page (form mode inside the QCO and Confirmation tabs).
 */
class QcoFormProps
{
    /**
     * PM choices of the inline "FG not there yet?" form. Wrapped in
     * Inertia::optional by the callers, so it is only loaded when that
     * form opens (router.reload only: ['fgPmOptions']).
     *
     * @return Collection<int, array{value: string, label: string}>
     */
    public static function pmOptions(): Collection
    {
        return MdPackagingMaterial::query()->where('is_active', 1)->orderBy('pm_code')
            ->get(['pm_code', 'name'])
            ->map(fn ($p) => ['value' => $p->pm_code, 'label' => $p->pm_code.' — '.$p->name])->values();
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(Request $request, ?QcoForm $form): array
    {
        $option = fn (string $type) => MasterOption::query()
            ->where('type', $type)->where('is_active', 1)->whereNull('deleted_at')
            ->orderBy('sort_order')->orderBy('name')->pluck('name');

        $fg = $form?->fg_code ? MdFinishedGood::query()->where('fg_code', $form->fg_code)->first() : null;

        return [
            'form' => $form === null ? null : [
                'id' => $form->id,
                'case_id' => $form->case_id,
                'case_no' => $form->validationCase?->journey_no ?: $form->validationCase?->case_no,
                'qco_number' => $form->qco_number,
                'type_of_order' => $form->type_of_order,
                'issue_date' => $form->issue_date?->toDateString(),
                'mkt_staff_name' => $form->mkt_staff_name,
                'mkt_staff_email' => $form->mkt_staff_email,
                'team_leader_name' => $form->team_leader_name,
                'team_leader_email' => $form->team_leader_email,
                'client_name' => $form->client_name,
                'client_code' => $form->client_code,
                'pic_name' => $form->pic_name,
                'client_phone' => $form->client_phone,
                'client_email' => $form->client_email,
                'business_type' => $form->business_type,
                'brand' => $form->brand,
                'product_name' => $form->product_name,
                'fg_code' => $form->fg_code,
                'fg_name' => $fg?->name,
                'product_type' => $form->product_type,
                'packaging_type' => $form->packaging_type,
                'netto_weight' => $form->netto_weight,
                'order_qty' => $form->order_qty,
                'yearly_forecast' => $form->yearly_forecast,
                'target_launching' => $form->target_launching?->toDateString(),
                'destination' => $form->destination,
                'monthly_closing' => $form->monthly_closing?->toDateString(),
                'notes' => $form->notes,
            ],
            'blocks' => QcoFormTemplate::blocks($form?->only([
                'pm_items', 'certifications', 'validation_stage', 'manufacturing_stage', 'category', 'approvals', 'final_status',
            ])),
            'template' => [
                'orderTypes' => QcoFormTemplate::ORDER_TYPES,
                'businessTypes' => QcoFormTemplate::BUSINESS_TYPES,
                'sources' => QcoFormTemplate::SOURCES,
                'risks' => QcoFormTemplate::RISKS,
                'approvalStatuses' => QcoFormTemplate::APPROVAL_STATUSES,
                'categoryFields' => QcoFormTemplate::CATEGORY_FIELDS,
                'pmSections' => array_keys(QcoFormTemplate::PM_SECTIONS),
            ],
            'customers' => CustomerCatalog::options(),
            'packagingTypes' => $option('product_type'),
            'canEdit' => ValidationRoles::isQaEditor($request->user()),
            'defaults' => [
                'issue_date' => now()->toDateString(),
            ],
        ];
    }
}
