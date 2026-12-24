<?php

namespace App\Services\Ai\Bot\Forms;

use App\Actions\Trials\SaveTrialWeighing;
use App\Models\Trial;
use App\Models\TrialEditPermission;
use App\Models\TrialWeighing;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Weighing samples of one's own trial, pasted as a row of numbers instead of typed box by box. */
class FillWeighingForm extends ChatForm
{
    private const SECTIONS = ['Packaging', 'Filling'];

    private const STATUSES = ['Draft', 'Need Revision'];

    private const MAX_SAMPLES = 200;

    /** decimal(12,3) */
    private const MAX_WEIGHT = 999999999.999;

    public function __construct(private readonly SaveTrialWeighing $save) {}

    public function key(): string
    {
        return 'fill_weighing';
    }

    public function deny(User $user): ?string
    {
        if (! $user->isStaff()) {
            return __('bot_form.forms.fill_weighing.denied');
        }

        if ($this->options($user, 'trial', []) !== []) {
            return null;
        }

        return __('bot_form.forms.fill_weighing.no_trial');
    }

    public function guides(): array
    {
        return ['weighing'];
    }

    public function subject(): string
    {
        return '(?:hasil timbangan?|timbangan?|penimbangan|weighing|berat sampel|berat sample|sampel timbangan?|칭량|중량)';
    }

    public function fields(User $user): array
    {
        return ['trial' => true, 'section' => true, 'samples' => true];
    }

    public function describe(): array
    {
        return [
            'trial' => 'Kode trial (TRIAL-...) atau nama produknya',
            'section' => 'Bagian yang ditimbang: Packaging (kemasan kosong) atau Filling (setelah diisi)',
            'samples' => 'Deretan angka berat sampel dalam gram, disalin persis termasuk koma dan titiknya',
        ];
    }

    public function freeText(): array
    {
        return ['samples'];
    }

    public function options(User $user, string $field, array $values, string $search = ''): array
    {
        if ($field === 'section') {
            return array_map(fn (string $s) => ['value' => $s, 'label' => __('bot_form.forms.fill_weighing.sections.'.$s)], self::SECTIONS);
        }
        if ($field !== 'trial') {
            return [];
        }

        $like = '%'.addcslashes(trim($search), '%_\\').'%';
        $granted = TrialEditPermission::query()->where('user_id', $user->id)->where('can_edit', true)->whereNull('revoked_at')->pluck('trial_id');

        return array_values(Trial::query()->whereNull('deleted_at')->whereIn('progress_status', self::STATUSES)
            ->where(fn ($q) => $q->where('created_by', $user->email)->orWhere('progress_status', 'Need Revision')->orWhereIn('id', $granted))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('trial_code', 'like', $like)->orWhere('product_name', 'like', $like)))
            ->orderByRaw('CASE WHEN created_by = ? THEN 0 ELSE 1 END', [$user->email])
            ->orderByDesc('id')->limit(40)->get()
            ->filter(fn (Trial $t) => Gate::forUser($user)->allows('update', $t))
            ->take(8)
            ->map(fn (Trial $t) => ['value' => $t->trial_code, 'label' => $t->trial_code.' · '.$t->product_name])
            ->all());
    }

    public function accept(User $user, string $field, string $answer, array $values): mixed
    {
        return match ($field) {
            'trial' => $this->choose($field, $answer, $this->options($user, $field, $values, $answer)),
            'section' => $this->section($answer),
            default => $this->numbers($answer),
        };
    }

    public function show(string $field, mixed $value): string
    {
        if ($field === 'trial') {
            return $value.' · '.Trial::query()->where('trial_code', $value)->value('product_name');
        }
        if ($field === 'section') {
            return __('bot_form.forms.fill_weighing.sections.'.$value);
        }

        $numbers = array_map('floatval', (array) $value);
        if ($numbers === []) {
            return '-';
        }

        return __('bot_form.forms.fill_weighing.stats', [
            'count' => count($numbers),
            'avg' => self::format(array_sum($numbers) / count($numbers)),
            'min' => self::format(min($numbers)),
            'max' => self::format(max($numbers)),
        ])."\n".implode(' · ', array_map(self::format(...), $numbers));
    }

    public function warning(array $values): ?string
    {
        $old = TrialWeighing::query()
            ->whereIn('trial_id', Trial::query()->where('trial_code', $values['trial'] ?? '')->select('id'))
            ->where('section', $values['section'] ?? '')->whereNotNull('weight_value')->count();

        if ($old === 0) {
            return null;
        }

        return __('bot_form.forms.fill_weighing.replaces', ['count' => $old]);
    }

    public function save(User $user, array $values): array
    {
        $trial = Trial::query()->whereNull('deleted_at')->whereIn('progress_status', self::STATUSES)->where('trial_code', $values['trial'])->firstOrFail();
        Gate::forUser($user)->authorize('update', $trial);

        $samples = array_values((array) $values['samples']);
        ($this->save)($trial, $values['section'], false, array_combine(range(1, count($samples)), $samples), $user);

        $next = $values['section'] === 'Packaging'
            ? route('trials.weighing.edit', ['trial' => $trial->id, 'section' => 'Filling'], false)
            : route('trials.attachments.edit', ['trial' => $trial->id], false);

        return [
            'text' => __('bot_form.forms.fill_weighing.done', ['count' => count($samples), 'section' => $this->show('section', $values['section']), 'code' => $trial->trial_code]),
            'href' => $next,
            'link' => __('bot_form.forms.fill_weighing.link_'.strtolower($values['section'])),
        ];
    }

    private function section(string $answer): string
    {
        return match (true) {
            preg_match('/pack|kemas|kosong|포장|용기/iu', $answer) === 1 => 'Packaging',
            preg_match('/fill|isi|충전/iu', $answer) === 1 => 'Filling',
            default => $this->fail('section', __('bot_form.forms.fill_weighing.section_unclear')),
        };
    }

    /**
     * "2,14 2,15", "2.14, 2.15", one number per line, with or without "g". A comma between digits is a decimal
     * comma unless the same piece also uses points or more commas. What cannot be read for certain is refused.
     *
     * @return list<string>
     */
    private function numbers(string $answer): array
    {
        $answer = preg_replace('/(?<=\d)\s*(?:grams?|gr|g)(?![\p{L}])/iu', ' ', $answer) ?? $answer;
        $pieces = preg_split('/[\s;|]+|,(?=\s)/u', $answer, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $numbers = [];
        foreach ($pieces as $piece) {
            // "1." or "2)" in front of a sample is only its number.
            if (preg_match('/^\d{1,3}[.):]$/', $piece) === 1) {
                continue;
            }
            $commas = substr_count($piece, ',');
            $parts = match (true) {
                $commas === 0 => [$piece],
                $commas === 1 && ! str_contains($piece, '.') => [str_replace(',', '.', $piece)],
                $commas === 1 && preg_match('/^\d{1,3}\.\d{3},\d+$/', $piece) === 1 => $this->fail('samples', __('bot_form.forms.fill_weighing.ambiguous', ['value' => $piece])),
                default => array_filter(explode(',', $piece), fn (string $p) => $p !== ''),
            };
            foreach ($parts as $part) {
                if (preg_match('/^\d+(?:\.\d+)?$/', $part) !== 1 || (float) $part > self::MAX_WEIGHT) {
                    $this->fail('samples', __('bot_form.forms.fill_weighing.not_a_number', ['value' => mb_substr($part, 0, 30)]));
                }
                $numbers[] = $part;
            }
        }
        if ($numbers === []) {
            $this->fail('samples', __('bot_form.forms.fill_weighing.empty'));
        }
        if (count($numbers) > self::MAX_SAMPLES) {
            $this->fail('samples', __('bot_form.forms.fill_weighing.too_many', ['max' => self::MAX_SAMPLES]));
        }

        return $numbers;
    }

    private static function format(float $number): string
    {
        $text = rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');

        return app()->getLocale() === 'id' ? str_replace('.', ',', $text) : $text;
    }
}
