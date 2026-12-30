<?php

namespace App\Http\Requests\Improvements;

use App\Models\Improvement;
use App\Models\MasterOption;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SaveImprovementRequest extends FormRequest
{
    public const MAX_FILES = 10;

    public function authorize(): bool
    {
        $improvement = $this->route('improvement');

        return $improvement
            ? (bool) $this->user()?->can('update', Improvement::whereNull('deleted_at')->findOrFail((int) $improvement))
            : (bool) $this->user()?->can('create', Improvement::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('improvement')
            ? Improvement::whereNull('deleted_at')->find((int) $this->route('improvement'))
            : null;

        return [
            'title' => ['required', 'string', 'max:255'],
            // Department and type come from the masters (`department`, plus the
            // submitter's own department, and `improvement_type`); a value an old
            // row already holds stays valid.
            'department' => ['required', 'string', 'max:100', $this->fromMaster(self::departments($this->user()), $current?->department)],
            'type' => ['nullable', 'string', 'max:50', $this->fromMaster(self::types(), $current?->type)],
            'from_trial' => ['nullable', 'integer'],
            'issue' => ['required', 'string', 'max:5000'],
            'background' => ['required', 'string', 'max:5000'],
            'purpose' => ['nullable', 'string', 'max:5000'],
            'goals' => ['nullable', 'string', 'max:5000'],
            'saving_mp' => ['nullable', 'string', 'max:255'],
            'quality_metric' => ['nullable', 'string', 'max:255'],
            'links' => ['nullable', 'string', 'max:5000'],
            // A new request must show the actual condition, else PIE can't judge it.
            // Type and size per file are checked by ProjectUploadGuard.
            ...($current === null ? [
                'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
                'files.*' => ['file'],
                'file_description' => ['nullable', 'string', 'max:1000'],
            ] : []),
        ];
    }

    /**
     * The Department master, plus the submitter's own department when the
     * master doesn't list it (accounts still hold older codes such as RNI or
     * QAC). An empty master falls back to the review teams.
     *
     * @return list<string>
     */
    public static function departments(?User $user = null): array
    {
        $names = User::departmentNames() ?: User::reviewerDepartmentCodes();
        $own = $user === null ? '' : self::ownDepartment($user);

        return array_values(array_unique(array_filter([...$names, $own], fn (string $code) => $code !== '')));
    }

    /** The submitter's department, or their review team when the account has none. */
    public static function ownDepartment(User $user): string
    {
        return User::normalizeReviewDepartment($user->department) ?: User::normalizeReviewDepartment($user->review_unit);
    }

    /** @return list<string> active `improvement_type` master names */
    public static function types(): array
    {
        $names = MasterOption::query()
            ->where('type', 'improvement_type')
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return array_values(array_map(fn ($name) => (string) $name, $names));
    }

    /**
     * @param  list<string>  $allowed
     */
    private function fromMaster(array $allowed, ?string $keep): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($allowed, $keep): void {
            $value = trim((string) $value);
            if ($value === '' || $value === trim((string) $keep)) {
                return;
            }
            if (! in_array($value, $allowed, true)) {
                $fail(__('improvements.errors.not_in_master', ['field' => __("improvements.fields.{$attribute}")]));
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.required' => __('improvements.errors.files_required'),
            'files.*.file' => __('improvements.errors.file_failed'),
            'files.*.uploaded' => __('improvements.errors.file_failed'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('improvements.fields.title'),
            'issue' => __('improvements.fields.issue'),
            'background' => __('improvements.fields.background'),
            'files' => __('improvements.fields.files'),
            'department' => __('improvements.fields.department'),
        ];
    }
}
