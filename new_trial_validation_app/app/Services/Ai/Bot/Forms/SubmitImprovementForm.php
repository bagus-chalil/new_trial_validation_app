<?php

namespace App\Services\Ai\Bot\Forms;

use App\Http\Requests\Improvements\SaveImprovementRequest;
use App\Models\Improvement;
use App\Models\User;
use App\Services\Validation\ValidationRoles;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * An improvement idea from another department, as on Projects > Improvement. A request needs a photo, video or
 * document and chat takes no files, so the answers are handed to the normal form, where the user adds the
 * file and submits.
 */
class SubmitImprovementForm extends ChatForm
{
    private const DRAFT_SECONDS = 7200;

    /** @return array<string, string>|null answers waiting for their photos */
    public static function draft(User $user): ?array
    {
        $draft = Cache::get(self::draftKey($user));

        return is_array($draft) ? $draft : null;
    }

    public static function forgetDraft(User $user): void
    {
        Cache::forget(self::draftKey($user));
    }

    private static function draftKey(User $user): string
    {
        return 'improvement-draft:'.$user->id;
    }

    public function key(): string
    {
        return 'submit_improvement';
    }

    public function deny(User $user): ?string
    {
        if (ValidationRoles::isPie($user)) {
            return __('improvements.errors.pie_use_project');
        }

        if (Gate::forUser($user)->allows('create', Improvement::class)) {
            return null;
        }

        return __('bot_form.forms.submit_improvement.denied');
    }

    public function guides(): array
    {
        return ['submit_improvement'];
    }

    public function subject(): string
    {
        return '(?:improvement|improvements|usulan perbaikan|ide perbaikan|개선(?:안| 제안)?)';
    }

    public function fields(User $user): array
    {
        $fields = ['title' => true, 'issue' => true, 'background' => true, 'purpose' => false, 'department' => true];

        return SaveImprovementRequest::types() === [] ? $fields : [...$fields, 'type' => false];
    }

    public function describe(): array
    {
        return [
            'title' => 'Judul singkat usulan improvement',
            'issue' => 'Masalah yang terjadi sekarang',
            'background' => 'Latar belakang: kondisi atau proses saat ini',
            'purpose' => 'Tujuan atau hasil yang diharapkan',
            'department' => 'Kode department pengusul: '.implode(', ', SaveImprovementRequest::departments()),
            'type' => 'Jenis improvement: '.implode(', ', SaveImprovementRequest::types()),
        ];
    }

    public function freeText(): array
    {
        return ['title', 'issue', 'background', 'purpose'];
    }

    public function labels(): array
    {
        return ['title' => 'judul(?:nya)?|title|제목', 'issue' => 'masalah(?:nya)?|issue|problem|문제', 'background' => 'latar belakang(?:nya)?|background|배경', 'purpose' => 'tujuan(?:nya)?|purpose|목적', 'department' => 'department|departemen|dept|부서', 'type' => 'jenis(?:nya)?|type|유형'];
    }

    public function defaults(User $user): array
    {
        foreach ([$user->department, $user->review_unit, $user->role] as $own) {
            $code = User::normalizeReviewDepartment($own);
            if (in_array($code, SaveImprovementRequest::departments($user), true)) {
                return ['department' => $code];
            }
        }

        return [];
    }

    public function options(User $user, string $field, array $values, string $search = ''): array
    {
        $names = match ($field) {
            'department' => SaveImprovementRequest::departments($user),
            'type' => SaveImprovementRequest::types(),
            default => [],
        };
        if ($search !== '') {
            $names = array_filter($names, fn (string $n) => str_contains(mb_strtolower($n), mb_strtolower(trim($search))));
        }

        return array_values(array_map(fn (string $n) => ['value' => $n, 'label' => $n], $names));
    }

    public function accept(User $user, string $field, string $answer, array $values): mixed
    {
        if (in_array($field, ['department', 'type'], true)) {
            $answer = $this->choose($field, $answer, $this->options($user, $field, $values, $answer));
        }

        $request = $this->request($user);

        return trim((string) Validator::make([$field => trim($answer)], [$field => $request->rules()[$field]], [], $request->attributes())->validate()[$field]);
    }

    /** The page's own rules, for this user (the department list depends on the submitter). */
    private function request(User $user): SaveImprovementRequest
    {
        $request = new SaveImprovementRequest;
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function save(User $user, array $values): array
    {
        $request = $this->request($user);
        $rules = array_intersect_key($request->rules(), $this->fields($user));
        $data = Validator::make($values, $rules, [], $request->attributes())->validate();
        Cache::put(self::draftKey($user), $data, self::DRAFT_SECONDS);

        return [
            'text' => __('bot_form.forms.submit_improvement.done', ['title' => $data['title']]),
            'href' => route('projects.improvements.index', ['ajukan' => 1, 'draft' => 1], false),
            'link' => __('bot_form.forms.submit_improvement.link'),
        ];
    }
}
