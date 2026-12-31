<?php

namespace App\Http\Requests\Admin;

use App\Models\OrgUnit;
use App\Services\Org\OrgStructure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveOrgUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-access-rights');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Only read when adding; a unit is never moved to another parent.
            'parent_id' => ['nullable', 'integer', Rule::in(app(OrgStructure::class)->units()->keys()->all())],
            'name' => ['required', 'string', 'max:100'],
            'work_team' => ['nullable', 'string', Rule::in([...OrgStructure::WORK_TEAMS, OrgStructure::NO_TEAM])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $units = app(OrgStructure::class)->units();
            $unit = $this->route('orgUnit');
            $parentId = $unit instanceof OrgUnit ? $unit->parent_id : ($this->filled('parent_id') ? $this->integer('parent_id') : null);

            if (! $unit instanceof OrgUnit && $parentId !== null && $units->get($parentId)?->level === 'part') {
                $validator->errors()->add('parent_id', __('admin.org.errors.too_deep'));
            }

            $name = mb_strtoupper(trim((string) $this->input('name')));
            $taken = $units->contains(fn (OrgUnit $u) => $u->parent_id === $parentId
                && mb_strtoupper($u->name) === $name
                && ! ($unit instanceof OrgUnit && $u->id === $unit->id));
            if ($taken) {
                $validator->errors()->add('name', __('admin.org.errors.name_taken'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('admin.attributes.name'),
            'work_team' => __('admin.attributes.work_team'),
            'sort_order' => __('admin.attributes.sort_order'),
        ];
    }
}
