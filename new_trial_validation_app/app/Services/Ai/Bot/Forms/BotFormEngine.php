<?php

namespace App\Services\Ai\Bot\Forms;

use App\Models\User;
use App\Services\Ai\Bot\BotLlmRouter;
use App\Services\Ai\Bot\Guides\GuideFinder;
use App\Services\Ai\InsightClient;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Filling in a form by chat: one question at a time, then a summary, then the user saves. The answers wait in
 * the cache under the user's own id and a random token; nothing reaches the database before the user confirms,
 * and at that moment access and every value are checked again.
 *
 * The AI only copies values out of a sentence. It never picks the form's outcome, and what it copied is
 * validated and shown for confirmation like a typed answer.
 */
class BotFormEngine
{
    private const CANCEL = '/^\s*(?:batal(?:kan)?|cancel|stop|gak jadi|ga jadi|tidak jadi|nggak jadi|취소)\s*[.!]*\s*$/iu';

    private const SKIP = '/^\s*(?:lewati|lewat|skip|kosong(?:kan)?|tidak ada|gak ada|ga ada|nggak ada|tdk ada|none|no|nanti(?: saja| aja)?|-|건너뛰기|없음)\s*[.!]*\s*$/iu';

    /** "Simpan" while an optional question is open: enough filled in, on to the summary. */
    private const ENOUGH = '/^\s*(?:(?:sudah|udah|langsung|ya|oke|ok)[\s,]+)*(?:simpan|save|cukup|selesai|저장|완료)(?:\s+(?:saja|aja|dulu|itu saja|itu aja))?\s*[.!]*\s*$/iu';

    private const CONFIRM = '/^\s*(?:ya|iya|yes|ok|oke|okay|benar|betul|sudah benar|simpan|ya,? simpan|save|네|예|저장)\s*[.!]*\s*$/iu';

    /** "Tolong bantu saya tambahkan ..." up to the subject. */
    private const REQUEST = '/^\s*(?:(?:hai|halo|bot|kak|min|pak|bu|mas|mbak|mba|tolong|tlg|mohon|minta|bisa|bantu(?:in)?|saya|aku|kami|mau|ingin|pengen|coba|please|can you|could you|help me|i want to|i would like to|to)[\s,]+)*'
        .'(?:tambah(?:kan|in|i)?|nambah(?:kan|in)?|menambah(?:kan)?|buat(?:kan|in)?|bikin(?:kan|in)?|daftar(?:kan|in)|mendaftarkan|input(?:kan)?|masukkan|masukin|isi(?:kan|in)?|mengisi|catat(?:kan)?|ajukan|mengajukan|usulkan|add|create|register|enter|fill in|submit)\s+'
        .'(?:(?:data|master|satu|sebuah|1|baru|a|an|new|the|usulan|untuk|for)\s+)*%s(?![\p{L}\p{N}])/iu';

    /** Korean puts the act last: "고객사 추가해 주세요". */
    private const REQUEST_KO = '/^\s*(?:새\s*)?%s(?:을|를)?\s*(?:추가|등록|입력|제출)/iu';

    /** @var array<string, ChatForm> */
    private array $forms = [];

    public function __construct(
        private readonly InsightClient $insights,
        AddCustomerForm $customer,
        AddBrandForm $brand,
        SubmitImprovementForm $improvement,
        FillWeighingForm $weighing,
    ) {
        foreach ([$customer, $brand, $improvement, $weighing] as $form) {
            $this->forms[$form->key()] = $form;
        }
    }

    public function enabled(): bool
    {
        return (bool) config('ai.bot_form.enabled');
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->forms);
    }

    public function forGuide(string $slug): ?ChatForm
    {
        if (! $this->enabled()) {
            return null;
        }
        foreach ($this->forms as $form) {
            if (in_array($slug, $form->guides(), true)) {
                return $form;
            }
        }

        return null;
    }

    /** The form a sentence asks for ("tolong tambahkan customer PT Maju"), or null. Questions are never requests. */
    public function requested(string $message): ?ChatForm
    {
        if (! $this->enabled()) {
            return null;
        }
        $isQuestion = str_ends_with(rtrim($message), '?') && preg_match('/tolong|bantu|please|can you|could you/iu', $message) !== 1;
        if ($isQuestion || GuideFinder::kind($message) !== null) {
            return null;
        }
        foreach ($this->forms as $form) {
            if (preg_match(sprintf(self::REQUEST, $form->subject()), $message) === 1 || preg_match(sprintf(self::REQUEST_KO, $form->subject()), $message) === 1) {
                return $form;
            }
        }

        return null;
    }

    /**
     * @param  string  $message  the sentence that started it, whose values are filled in already
     * @return array<string, mixed> what the widget shows
     */
    public function start(User $user, string $key, string $message = ''): array
    {
        $form = $this->forms[$key];
        if (($denied = $form->deny($user)) !== null) {
            return $this->closed($form, 'denied', $denied);
        }

        $state = ['form' => $key, 'values' => $form->defaults($user), 'skipped' => [], 'field' => null];
        $errors = [];
        if ($this->saysMore($form, $message)) {
            [$state, $errors] = $this->apply($user, $form, $state, $this->extract($user, $form, $message, array_keys($form->fields($user))));
        }
        $token = Str::random(32);
        $state['field'] = $this->nextField($user, $form, $state);
        $this->put($user, $token, $state);

        return $this->view($user, $token, $form, $state, $errors[$state['field']] ?? null);
    }

    /**
     * One step of a running form.
     *
     * @param  'answer'|'skip'|'edit'|'save'|'cancel'  $action
     * @return array<string, mixed>
     */
    public function step(User $user, string $token, string $action, string $value = '', ?string $field = null): array
    {
        /** @var Lock $lock */
        $lock = Cache::lock($this->key($user, $token).':lock', 60);

        return $lock->block(20, fn () => $this->handle($user, $token, $action, trim($value), $field));
    }

    /** @return array<string, mixed> */
    private function handle(User $user, string $token, string $action, string $value, ?string $field): array
    {
        $state = Cache::get($this->key($user, $token));
        $form = is_array($state) ? ($this->forms[$state['form'] ?? ''] ?? null) : null;
        if (! is_array($state) || $form === null) {
            return ['step' => 'expired', 'text' => __('bot_form.expired')];
        }
        // A second click on Save gets the first result again instead of a second record.
        if (isset($state['done'])) {
            return $state['done'];
        }

        if ($action === 'answer') {
            $action = match (true) {
                preg_match(self::CANCEL, $value) === 1 => 'cancel',
                $state['field'] === null && preg_match(self::CONFIRM, $value) === 1 => 'save',
                $state['field'] !== null && ! $form->fields($user)[$state['field']] && (preg_match(self::SKIP, $value) === 1 || preg_match(self::ENOUGH, $value) === 1) => 'skip',
                default => 'answer',
            };
        }

        return match ($action) {
            'cancel' => $this->cancel($user, $token, $form),
            'save' => $this->save($user, $token, $form, $state),
            'skip' => $this->skip($user, $token, $form, $state),
            'edit' => $this->edit($user, $token, $form, $state, (string) $field),
            default => $this->answer($user, $token, $form, $state, $value),
        };
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function answer(User $user, string $token, ChatForm $form, array $state, string $answer): array
    {
        $field = $state['field'];
        $free = $field !== null && in_array($field, $form->freeText(), true);
        if (! $free && (str_ends_with($answer, '?') || GuideFinder::kind($answer) === 'how')) {
            // A question in between: the bot answers it, then this form goes on where it was.
            return ['step' => 'question'] + $this->view($user, $token, $form, $state);
        }

        if ($field === null) {
            return $this->correct($user, $token, $form, $state, $answer);
        }

        $own = $form->labels()[$field] ?? null;
        $plain = $own === null ? $answer : (preg_replace('/^\s*(?:'.$own.')(?:\s+(?:adalah|yaitu|is|baru|customer|brand))*\s*[:=]?\s+/iu', '', $answer) ?? $answer);
        $others = array_diff_key($form->labels(), [$field => true]);
        $mentionsOthers = ! $free && $others !== [] && preg_match('/(?<![\p{L}\p{N}])(?:'.implode('|', $others).')\s*[:=]?\s+\S/iu', $plain) === 1;

        $error = null;
        if ($mentionsOthers) {
            [$next, $errors] = $this->apply($user, $form, $state, $this->extract($user, $form, $answer, $this->open($user, $form, $state)));
            if ($next['values'] !== $state['values']) {
                return $this->advance($user, $token, $form, $next, $errors);
            }
        }
        try {
            $state['values'][$field] = $form->accept($user, $field, $plain, $state['values']);
            unset($state['choices'][$field]);

            return $this->advance($user, $token, $form, $state);
        } catch (ChooseOption $choose) {
            $state['choices'][$field] = $choose->options;
            $this->put($user, $token, $state);

            return $this->view($user, $token, $form, $state, __('bot_form.choose_one'));
        } catch (ValidationException $e) {
            $error = $this->message($e);
        }

        // "Punya PT Maju yang di Bekasi": the value sits inside a sentence.
        if (! $free && ! $mentionsOthers && str_word_count($plain) > 2) {
            [$next] = $this->apply($user, $form, $state, $this->extract($user, $form, $answer, [$field]));
            if (isset($next['values'][$field])) {
                return $this->advance($user, $token, $form, $next);
            }
        }

        return $this->view($user, $token, $form, $state, $error);
    }

    /**
     * Free text on the summary: "kodenya salah, harusnya KKI-MJU".
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function correct(User $user, string $token, ChatForm $form, array $state, string $answer): array
    {
        [$next, $errors] = $this->apply($user, $form, $state, $this->extract($user, $form, $answer, array_keys($form->fields($user))));
        if ($errors !== []) {
            $next['field'] = array_key_first($errors);
            $this->put($user, $token, $next);

            return $this->view($user, $token, $form, $next, $errors[$next['field']]);
        }
        if ($next['values'] === $state['values']) {
            return $this->view($user, $token, $form, $state, __('bot_form.confirm_unclear'));
        }

        return $this->advance($user, $token, $form, $next);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private function advance(User $user, string $token, ChatForm $form, array $state, array $errors = []): array
    {
        $state['skipped'] = array_values(array_diff($state['skipped'], array_keys($state['values'])));
        $state['field'] = $this->nextField($user, $form, $state);
        $this->put($user, $token, $state);

        return $this->view($user, $token, $form, $state, $errors[$state['field']] ?? null);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function skip(User $user, string $token, ChatForm $form, array $state): array
    {
        $field = $state['field'];
        if ($field === null) {
            return $this->view($user, $token, $form, $state);
        }
        if ($form->fields($user)[$field]) {
            return $this->view($user, $token, $form, $state, __('bot_form.required'));
        }
        unset($state['values'][$field]);
        $state['skipped'][] = $field;

        return $this->advance($user, $token, $form, $state);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function edit(User $user, string $token, ChatForm $form, array $state, string $field): array
    {
        if (array_key_exists($field, $form->fields($user))) {
            $state['field'] = $field;
            unset($state['choices'][$field]);
            $this->put($user, $token, $state);
        }

        return $this->view($user, $token, $form, $state);
    }

    /** @return array<string, mixed> */
    private function cancel(User $user, string $token, ChatForm $form): array
    {
        Cache::forget($this->key($user, $token));

        return $this->closed($form, 'cancelled', __('bot_form.cancelled'));
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function save(User $user, string $token, ChatForm $form, array $state): array
    {
        if (($denied = $form->deny($user)) !== null) {
            Cache::forget($this->key($user, $token));

            return $this->closed($form, 'denied', $denied);
        }

        // Minutes may have passed since the answers were given (a name taken, a trial sent for review).
        $missing = $this->nextField($user, $form, $state);
        if ($missing !== null || $state['field'] !== null) {
            $state['field'] = $missing ?? $state['field'];
            $this->put($user, $token, $state);

            return $this->view($user, $token, $form, $state, __('bot_form.required'));
        }

        try {
            $done = $form->save($user, $state['values']);
        } catch (ValidationException $e) {
            $field = (string) array_key_first($e->errors());
            $state['field'] = array_key_exists($field, $form->fields($user)) ? $field : array_key_last($form->fields($user));
            $this->put($user, $token, $state);

            return $this->view($user, $token, $form, $state, $this->message($e));
        } catch (\Throwable $e) {
            Log::warning('Bot form could not be saved', ['form' => $form->key(), 'error' => $e->getMessage()]);

            return $this->view($user, $token, $form, $state, __('bot_form.save_failed'));
        }

        $result = $this->closed($form, 'done', $done['text']) + ['href' => $done['href'], 'link' => $done['link']];
        $this->put($user, $token, ['form' => $form->key(), 'done' => $result]);

        return $result;
    }

    /**
     * Take over values the AI copied from a sentence, each one validated.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, string>  $found
     * @return array{0: array<string, mixed>, 1: array<string, string>} state, errors per field
     */
    private function apply(User $user, ChatForm $form, array $state, array $found): array
    {
        $errors = [];
        foreach (array_keys($form->fields($user)) as $field) {
            if (! isset($found[$field])) {
                continue;
            }
            try {
                $state['values'][$field] = $form->accept($user, $field, $found[$field], $state['values']);
                unset($state['choices'][$field]);
            } catch (ChooseOption $choose) {
                unset($state['values'][$field]);
                $state['choices'][$field] = $choose->options;
                $errors[$field] = __('bot_form.choose_one');
            } catch (ValidationException $e) {
                $errors[$field] = $this->message($e);
            }
        }

        return [$state, $errors];
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    private function extract(User $user, ChatForm $form, string $message, array $fields): array
    {
        if (! config('ai.insights.enabled') || ! config('ai.bot_form.ai')) {
            return [];
        }
        $limiter = 'bot-form-ai:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiter, 20)) {
            return [];
        }
        RateLimiter::hit($limiter, 60);

        $describe = array_intersect_key($form->describe(), array_flip($fields));
        $result = $this->insights->fill(
            BotLlmRouter::mask(mb_substr($message, 0, 1500)),
            __('bot_form.forms.'.$form->key().'.title'),
            array_map(fn (string $name, string $text) => ['name' => $name, 'description' => $text], array_keys($describe), $describe),
            (int) config('ai.bot_form.timeout'),
        );

        return $result['ok'] ? array_intersect_key($result['values'], $describe) : [];
    }

    /** Whether the sentence holds more than the request itself. */
    private function saysMore(ChatForm $form, string $message): bool
    {
        if (trim($message) === '') {
            return false;
        }
        $rest = preg_replace([sprintf(self::REQUEST, $form->subject()), sprintf(self::REQUEST_KO, $form->subject())], '', $message) ?? '';
        $rest = preg_replace('/(?<![\p{L}])(?:baru|new|dong|ya|please|tolong|saya|untuk|via chat|lewat chat|해 ?주세요|해줘|하고 싶어요?)(?![\p{L}])/iu', ' ', $rest) ?? '';

        return preg_match('/[\p{L}\p{N}]{2,}/u', $rest) === 1;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string> fields without an answer
     */
    private function open(User $user, ChatForm $form, array $state): array
    {
        return array_values(array_filter(array_keys($form->fields($user)), fn (string $f) => ! array_key_exists($f, $state['values'])));
    }

    /** @param  array<string, mixed>  $state */
    private function nextField(User $user, ChatForm $form, array $state): ?string
    {
        return array_values(array_diff($this->open($user, $form, $state), $state['skipped']))[0] ?? null;
    }

    private function message(ValidationException $e): string
    {
        return (string) (array_values($e->errors())[0][0] ?? $e->getMessage());
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function view(User $user, string $token, ChatForm $form, array $state, ?string $error = null): array
    {
        $texts = 'bot_form.forms.'.$form->key();
        $fields = $form->fields($user);
        $field = $state['field'];
        $rows = [];
        foreach (array_keys($fields) as $name) {
            if (array_key_exists($name, $state['values']) || $field === null) {
                $rows[] = [
                    'field' => $name,
                    'label' => __("$texts.fields.$name.label"),
                    'value' => array_key_exists($name, $state['values']) ? $form->show($name, $state['values'][$name]) : '-',
                ];
            }
        }
        $base = ['token' => $token, 'form' => $form->key(), 'title' => __("$texts.title"), 'rows' => $rows, 'error' => $error];

        if ($field === null) {
            return $base + ['step' => 'confirm', 'text' => __('bot_form.confirm'), 'warning' => $form->warning($state['values'])];
        }

        return $base + [
            'step' => 'ask',
            'text' => __("$texts.fields.$field.ask"),
            'hint' => __("$texts.fields.$field.hint"),
            'field' => $field,
            'optional' => ! $fields[$field],
            // Several customers called "Zen": those stay on offer until one is picked.
            'options' => $state['choices'][$field] ?? $form->options($user, $field, $state['values']),
            'long' => in_array($field, $form->freeText(), true),
            'position' => (int) array_search($field, array_keys($fields), true) + 1,
            'total' => count($fields),
        ];
    }

    /** @return array<string, mixed> */
    private function closed(ChatForm $form, string $step, string $text): array
    {
        return ['step' => $step, 'form' => $form->key(), 'title' => __('bot_form.forms.'.$form->key().'.title'), 'text' => $text];
    }

    /** @param  array<string, mixed>  $state */
    private function put(User $user, string $token, array $state): void
    {
        Cache::put($this->key($user, $token), $state, (int) config('ai.bot_form.ttl'));
    }

    private function key(User $user, string $token): string
    {
        return 'bot-form:'.$user->id.':'.$token;
    }
}
