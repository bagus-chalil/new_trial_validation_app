<?php

namespace App\Services\Ai\Bot\Forms;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * One form the chatbot can fill in by asking. A form only describes its fields; BotFormEngine runs the talk.
 * Rules and saving are those of the normal page (same action, same gate), so chat is never a way around them.
 * Texts: lang/{locale}/bot_form.php under `forms.{key}`.
 *
 * @phpstan-type Option array{value: string, label: string}
 */
abstract class ChatForm
{
    abstract public function key(): string;

    /** Why this user may not use the form, or null when they may. */
    abstract public function deny(User $user): ?string;

    /** @return list<string> slugs of the guides that offer "fill in by chat" */
    abstract public function guides(): array;

    /** Pattern of the subject in a request like "tolong tambah ...": see BotFormEngine::requested(). */
    abstract public function subject(): string;

    /** @return array<string, bool> field => required, in the order they are asked */
    abstract public function fields(User $user): array;

    /** @return array<string, string> field => what it is, for the AI that copies values out of a sentence */
    abstract public function describe(): array;

    /**
     * The value to keep for one answer.
     *
     * @param  array<string, mixed>  $values  answers so far
     *
     * @throws ValidationException when the answer cannot be used (message shown to the user)
     * @throws ChooseOption when several things fit the answer
     */
    abstract public function accept(User $user, string $field, string $answer, array $values): mixed;

    /**
     * @param  array<string, mixed>  $values
     * @return array{text: string, href: string, link: string}
     */
    abstract public function save(User $user, array $values): array;

    /** @return array<string, mixed> answers known before asking */
    public function defaults(User $user): array
    {
        return [];
    }

    /**
     * Buttons under a question.
     *
     * @param  array<string, mixed>  $values
     * @return list<Option>
     */
    public function options(User $user, string $field, array $values, string $search = ''): array
    {
        return [];
    }

    /**
     * Words people put in front of the value ("kodenya ABC").
     *
     * @return array<string, string> field => pattern
     */
    public function labels(): array
    {
        return [];
    }

    /**
     * Fields taken word for word, however long.
     *
     * @return list<string>
     */
    public function freeText(): array
    {
        return [];
    }

    public function show(string $field, mixed $value): string
    {
        return (string) $value;
    }

    /** @param  array<string, mixed>  $values */
    public function warning(array $values): ?string
    {
        return null;
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * The one option the answer means: its value, its label, or the only one that contains it.
     *
     * @param  list<Option>  $found  options for that answer
     */
    protected function choose(string $field, string $answer, array $found): string
    {
        foreach ($found as $option) {
            if (in_array(mb_strtolower(trim($answer)), [mb_strtolower($option['value']), mb_strtolower($option['label'])], true)) {
                return $option['value'];
            }
        }
        if (count($found) === 1) {
            return $found[0]['value'];
        }
        if ($found === []) {
            $this->fail($field, __('bot_form.not_found', ['value' => mb_substr($answer, 0, 60)]));
        }

        throw new ChooseOption($found);
    }
}
