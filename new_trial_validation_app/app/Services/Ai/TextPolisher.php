<?php

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * "Rapikan dengan AI": rewrites what somebody typed in a form field into clear, professional wording. It
 * only suggests: the text goes back to the browser for a side-by-side preview and nothing is stored.
 *
 * People's names and e-mails are replaced by tokens before the text leaves the app and put back afterwards.
 * A rewrite that changed a number, dropped a token, or flipped a "not" is thrown away.
 */
class TextPolisher
{
    public const MAX_CHARS = 2000;

    public function __construct(private readonly InsightClient $insights) {}

    public static function enabled(): bool
    {
        return (bool) config('ai.insights.enabled') && (bool) config('ai.form_assist.enabled');
    }

    /** @return array{ok: true, text: string}|array{ok: false, code: 'busy'|'failed'|'unfaithful'} */
    public function polish(string $text, string $field): array
    {
        $text = trim($text);
        [$masked, $tokens] = $this->mask($text);

        // The Ollama server is serial: wait briefly for a running request, then say so.
        $lock = Cache::lock('vision-ollama-form-assist', (int) config('ai.form_assist.timeout') + 10);
        try {
            $lock->block((int) config('ai.form_assist.lock_wait_seconds'));
        } catch (LockTimeoutException) {
            return ['ok' => false, 'code' => 'busy'];
        }

        try {
            $result = $this->insights->summarize(InsightClient::KIND_FORM_TEXT_POLISH, $this->facts($masked, $field), 'id', (int) config('ai.form_assist.timeout'));
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return ['ok' => false, 'code' => 'failed'];
        }

        $polished = trim($result['text'], " \t\n\r\"“”");
        if ($polished === '' || mb_strlen($polished) > 2 * mb_strlen($masked) + 80
            || ! TextFidelity::sameNumbers($masked, $polished) || ! TextFidelity::sameVerdict($masked, $polished)
            || ! TextFidelity::keepsDoubt($masked, $polished)) {
            return ['ok' => false, 'code' => 'unfaithful'];
        }
        foreach (array_keys($tokens) as $token) {
            if (! str_contains($polished, $token)) {
                return ['ok' => false, 'code' => 'unfaithful'];
            }
        }

        return ['ok' => true, 'text' => strtr($polished, $tokens)];
    }

    /**
     * One fact per line, cut to what the Vision Service accepts.
     *
     * @return list<string>
     */
    private function facts(string $text, string $field): array
    {
        $facts = ['Kolom: '.$field];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (trim($line) !== '') {
                array_push($facts, ...mb_str_split(trim($line), 580));
            }
        }

        return array_slice($facts, 0, 40);
    }

    /** @return array{0: string, 1: array<string, string>} masked text, token => original */
    private function mask(string $text): array
    {
        $tokens = [];
        $swap = function (array $m) use (&$tokens): string {
            $token = array_search($m[0], $tokens, true);
            if ($token === false) {
                $token = '[orang'.(count($tokens) + 1).']';
                $tokens[$token] = $m[0];
            }

            return $token;
        };

        $text = preg_replace_callback('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $swap, $text) ?? $text;

        $names = User::query()->whereNotNull('name')->pluck('name')
            ->map(fn ($n) => trim((string) $n))->filter(fn (string $n) => mb_strlen($n) >= 4)->unique()
            ->sortByDesc(fn (string $n) => mb_strlen($n));
        foreach ($names as $name) {
            if (mb_stripos($text, $name) !== false) {
                $text = preg_replace_callback('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu', $swap, $text) ?? $text;
            }
        }

        return [$text, $tokens];
    }
}
