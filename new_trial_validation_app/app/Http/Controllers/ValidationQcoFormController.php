<?php

namespace App\Http\Controllers;

use App\Actions\Validation\SaveQcoForm;
use App\Http\Requests\Validation\SaveQcoFormRequest;
use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\QcoForm;
use App\Services\MasterData\CustomerCatalog;
use App\Services\Validation\ValidationRoles;
use App\Support\QcoFormTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product Journey phase 9: the QCO form (FR.MKT.003, NPD) that starts a
 * Journey. QA fills it; everybody logged in reads. Team approvals are only
 * recorded for now (they do not block anything until the pilot is done).
 */
class ValidationQcoFormController extends Controller
{
    public function create(Request $request): Response
    {
        abort_unless(ValidationRoles::isQaEditor($request->user()), 403);

        return $this->page($request, null);
    }

    public function show(Request $request, int $form): Response
    {
        $model = QcoForm::query()->whereNull('deleted_at')->with('validationCase:id,case_no,journey_no')->findOrFail($form);

        return $this->page($request, $model);
    }

    public function store(SaveQcoFormRequest $request, SaveQcoForm $action): RedirectResponse
    {
        $form = $action(null, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('qco_form.toast.created', ['number' => $form->qco_number])]);

        return to_route('journey.show', $form->case_id);
    }

    public function update(SaveQcoFormRequest $request, int $form, SaveQcoForm $action): RedirectResponse
    {
        $model = QcoForm::query()->whereNull('deleted_at')->findOrFail($form);
        $action($model, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('qco_form.toast.updated')]);

        return back();
    }

    private function page(Request $request, ?QcoForm $form): Response
    {
        $option = fn (string $type) => MasterOption::query()
            ->where('type', $type)->where('is_active', 1)->whereNull('deleted_at')
            ->orderBy('sort_order')->orderBy('name')->pluck('name');

        $fg = $form?->fg_code ? MdFinishedGood::query()->where('fg_code', $form->fg_code)->first() : null;

        return Inertia::render('validation/qco-forms/form', [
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
        ]);
    }
}
