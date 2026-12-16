<?php

namespace App\Http\Requests\Trials;

use App\Actions\Trials\CheckTrialCompleteness;
use App\Models\LineConfigurationLane;
use App\Models\Trial;
use App\Models\User;
use App\Support\SelfApprovalGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Port of the /trials/{id}/submit-review validation block in the legacy
 * app's public/index.php:740-762 — wizard Step 6 (Review & Submit). Legacy
 * checks completeness (trial_completeness()) before even showing the
 * Submit-for-Review button; here it's re-checked server-side as a
 * cross-field rule so a stale page can't bypass it.
 */
class SubmitTrialForReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trial = Trial::whereNull('deleted_at')->where('id', $this->route('trial'))->firstOrFail();

        return Gate::allows('submitForReview', $trial);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'departments' => ['required', 'array', 'min:1'],
            'departments.*' => [Rule::in(User::reviewerDepartmentCodes())],
            'reviewer_user_ids' => ['required', 'array'],
            // Approvers set in Konfigurasi Lane make the per-trial pick unnecessary.
            'approver_user_id' => [
                LineConfigurationLane::trialApproverIds() === [] ? 'required' : 'nullable',
                'integer',
                Rule::exists('users', 'id')
                    ->where('is_active', 1)
                    ->whereNull('deleted_at')
                    ->where(fn ($query) => User::applyEffectiveRoleIn($query, User::approverEligibleRoles())),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $trial = Trial::whereNull('deleted_at')->where('id', $this->route('trial'))->firstOrFail();
            $errors = (new CheckTrialCompleteness)($trial);

            if ($errors) {
                $validator->errors()->add('completeness', __('messages.validation.submit_incomplete', ['errors' => implode(' | ', $errors)]));
            }

            $departments = $this->departments();
            $reviewerUserIds = (array) $this->input('reviewer_user_ids', []);

            foreach ($departments as $department) {
                $reviewerId = $reviewerUserIds[$department] ?? null;

                if (! $reviewerId || ! ctype_digit((string) $reviewerId)) {
                    $validator->errors()->add('reviewer_user_ids', __('messages.validation.reviewer_required', ['department' => $department]));

                    continue;
                }

                $valid = User::query()
                    ->where('id', (int) $reviewerId)
                    ->where('is_active', 1)
                    ->whereNull('deleted_at')
                    ->whereRaw('UPPER(TRIM(review_unit)) = ?', [$department])
                    ->exists();

                if (! $valid) {
                    $validator->errors()->add('reviewer_user_ids', __('messages.validation.reviewer_invalid', ['department' => $department]));
                }
            }

            // Brief 02: the preparer is never picked as reviewer or approver.
            $pickedIds = array_merge(array_values($this->reviewerUserIds()), [(int) $this->input('approver_user_id')]);
            if (LineConfigurationLane::trialApproverIds() !== [] && ! $this->filled('approver_user_id')) {
                // Lane approvers: the preparer may be listed, but someone else must remain.
                $others = array_filter(
                    LineConfigurationLane::trialApproverIds(),
                    fn (int $id) => ! SelfApprovalGuard::isPreparerByEmail(User::find($id) ?? new User, $trial->created_by),
                );
                if ($others === []) {
                    $validator->errors()->add('approver_user_id', __('messages.validation.self_approval'));
                }
            }
            $preparer = User::query()->whereIn('id', array_filter($pickedIds))->get()
                ->first(fn (User $u) => SelfApprovalGuard::isPreparerByEmail($u, $trial->created_by));
            if ($preparer !== null) {
                $validator->errors()->add('approver_user_id', __('messages.validation.self_approval'));
            }
        });
    }

    /**
     * @return list<string>
     */
    public function departments(): array
    {
        return array_values(array_unique((array) $this->input('departments', [])));
    }

    /**
     * @return array<string, int>
     */
    public function reviewerUserIds(): array
    {
        $reviewerUserIds = (array) $this->input('reviewer_user_ids', []);
        $result = [];

        foreach ($this->departments() as $department) {
            $id = $reviewerUserIds[$department] ?? null;
            if ($id && ctype_digit((string) $id)) {
                $result[$department] = (int) $id;
            }
        }

        return $result;
    }
}
