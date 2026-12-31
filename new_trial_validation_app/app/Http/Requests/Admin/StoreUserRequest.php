<?php

namespace App\Http\Requests\Admin;

use App\Models\MasterOption;
use App\Models\User;
use App\Services\Org\OrgStructure;
use App\Services\Org\ReviewTeams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    /**
     * The account being changed: by id from the edit dialog (the email is
     * editable there), else an existing account with the same email.
     */
    public function target(): ?User
    {
        return $this->filled('id')
            ? User::where('id', $this->integer('id'))->first()
            : User::where('email', (string) $this->input('email'))->first();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $emailRules = ['required', 'email', 'max:191'];
        if ($this->filled('id')) {
            $emailRules[] = Rule::unique('users', 'email')->ignore($this->input('id'));
        }

        $target = $this->target();

        return [
            'id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:191'],
            'email' => $emailRules,
            // An existing account keeps its password when this stays empty.
            'password' => $target !== null ? ['nullable', 'string', 'min:8'] : ['required', 'string', 'min:8'],
            // Absent = unchanged: an Admin who may not change rights doesn't send these.
            'role' => [$target !== null ? 'sometimes' : 'required', 'required', 'string', Rule::in([...User::roleCategories(), ...array_filter([$target?->role])])],
            'org_unit_id' => ['sometimes', 'nullable', 'integer', Rule::in(app(OrgStructure::class)->units()->keys()->all())],
            'review_team' => ['sometimes', 'required', 'string', Rule::in([
                ReviewTeams::AUTO,
                ReviewTeams::NONE,
                ...MasterOption::query()->where('type', 'reviewer_department')->where('is_active', 1)->pluck('id')->map(fn ($id) => (string) $id)->all(),
            ])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('admin.attributes.name'),
            'email' => __('admin.attributes.email'),
            'password' => __('admin.attributes.password'),
            'role' => __('admin.attributes.role'),
            'org_unit_id' => __('admin.attributes.org_unit_id'),
            'review_team' => __('admin.attributes.review_team_id'),
        ];
    }
}
