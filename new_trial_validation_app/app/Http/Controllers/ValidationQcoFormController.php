<?php

namespace App\Http\Controllers;

use App\Actions\Validation\SaveQcoForm;
use App\Http\Requests\Validation\SaveQcoFormRequest;
use App\Models\QcoForm;
use App\Services\Validation\QcoFormProps;
use App\Services\Validation\ValidationRoles;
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

    public function show(Request $request, int $form): RedirectResponse
    {
        $model = QcoForm::query()->whereNull('deleted_at')->findOrFail($form);

        return to_route('journey.show', ['case' => $model->case_id, 'tab' => 'qco']);
    }

    public function store(SaveQcoFormRequest $request, SaveQcoForm $action): RedirectResponse
    {
        $form = $action(null, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('qco_form.toast.created', ['number' => $form->qco_number])]);

        return to_route('journey.show', ['case' => $form->case_id, 'tab' => 'qco']);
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
        return Inertia::render('validation/qco-forms/form', [
            ...QcoFormProps::for($request, $form),
            'fgPmOptions' => Inertia::optional(fn () => QcoFormProps::pmOptions()),
        ]);
    }
}
