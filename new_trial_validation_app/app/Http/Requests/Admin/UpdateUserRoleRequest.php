<?php

namespace App\Http\Requests\Admin;

use App\Models\MasterOption;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-access-rights');
    }

    /**
     * The frontend's Review Team <Select> uses a "__none" sentinel value for
     * "no review team" (Radix reserves an empty string internally for "no
     * selection", so it can't be used as a real item value) — normalize it
     * to null here before validation/persistence.
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('review_team_id') === '__none') {
            $this->merge(['review_team_id' => null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'app_role' => ['required', 'string', 'max:50'],
            'review_team_id' => [
                'nullable',
                Rule::in(
                    MasterOption::query()
                        ->where('type', 'reviewer_department')
                        ->where('is_active', 1)
                        ->pluck('id')
                        ->all()
                ),
            ],
            // From the Department master; a value the account already holds
            // (older codes such as PI or QAC) stays valid. "__none" clears it,
            // an absent or empty field leaves it untouched.
            'department' => ['nullable', 'string', 'max:100', Rule::in(['__none', ...User::departmentNames(), ...array_filter([$this->currentDepartment()])])],
        ];
    }

    private function currentDepartment(): ?string
    {
        $user = $this->route('user');

        return $user instanceof User ? trim((string) $user->department) : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'app_role' => __('admin.attributes.app_role'),
            'review_team_id' => __('admin.attributes.review_team_id'),
            'department' => __('admin.attributes.department'),
        ];
    }
}
