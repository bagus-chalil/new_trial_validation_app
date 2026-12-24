<?php

namespace App\Services\Ai\Bot\Guides;

use App\Models\User;
use App\Services\Ai\Bot\Forms\BotFormEngine;
use Illuminate\Support\Facades\Gate;

/**
 * A guide as a chat answer: the written steps (shown at once), the same text as facts for the AI, and the
 * buttons that take the asker further (fill in by chat, open the page, related questions).
 */
class GuideAnswer
{
    /** Offered when nothing comes close: where most questions start. */
    private const START = ['getting_started', 'app_flow', 'create_trial', 'my_work', 'use_bot'];

    public function __construct(private readonly GuideLibrary $library, private readonly BotFormEngine $forms) {}

    /**
     * @param  list<string>  $slugs  the best guide first
     * @return array{text: string, trials: array{}, suggestions: array{}, facts: string}
     */
    public function compose(User $user, string $question, array $slugs, ?string $previous = null): array
    {
        $facts = [__('ai.guide.fact_question', ['question' => $question])];
        if ($previous !== null) {
            $facts[] = __('ai.guide.fact_previous', ['question' => $previous]);
        }
        foreach ($slugs as $slug) {
            $facts = [...$facts, ...$this->facts($user, $slug)];
        }
        // "Terus habis itu?" is often answered by the guide that comes next.
        $next = array_filter(array_map(fn (string $slug) => $this->library->find($slug)['title'] ?? null, $this->library->find($slugs[0])['related'] ?? []));
        if ($next !== []) {
            $facts[] = __('ai.guide.fact_related', ['titles' => implode('; ', array_map(fn (array $title) => GuideLibrary::in($title, app()->getLocale(), ''), $next))]);
        }

        return ['text' => $this->text($user, $slugs[0]), 'trials' => [], 'suggestions' => [], 'facts' => implode("\n", $facts)];
    }

    /**
     * No guide fits: offer the closest ones, or the ones most people need first.
     *
     * @param  list<string>  $near
     * @return array{text: string, trials: array{}, suggestions: list<string>}
     */
    public function choose(array $near): array
    {
        $slugs = $near;
        if ($slugs === []) {
            $slugs = self::START;
        }

        return [
            'text' => __($near === [] ? 'ai.guide.choose' : 'ai.guide.near'),
            'trials' => [],
            'suggestions' => array_map(fn (string $slug) => $this->example($slug), array_slice($slugs, 0, 5)),
        ];
    }

    /**
     * @param  list<string>  $slugs
     * @return list<array<string, string>>
     */
    public function followUps(User $user, array $slugs): array
    {
        $guide = $this->library->find($slugs[0]);
        if ($guide === null) {
            return [];
        }

        $out = [];
        $form = $this->forms->forGuide($slugs[0]);
        if ($form !== null && $form->deny($user) === null) {
            $out[] = ['type' => 'form', 'label' => __('ai.guide.fill_by_chat'), 'form' => $form->key()];
        }
        if ($guide['link'] !== null && $this->allowed($user, $guide)) {
            $out[] = ['type' => 'link', 'label' => __('ai.guide.open_page'), 'href' => route($guide['link'], [], false)];
        }
        foreach (array_slice(array_unique([...$guide['related'], ...array_slice($slugs, 1)]), 0, 3) as $slug) {
            $related = $this->library->find($slug);
            if ($related !== null) {
                $out[] = ['type' => 'ask', 'label' => GuideLibrary::in($related['title'], app()->getLocale(), $slug), 'question' => $this->example($slug)];
            }
        }

        return $out;
    }

    private function example(string $slug): string
    {
        $guide = $this->library->find($slug);

        return GuideLibrary::in($guide['ask'] ?? [], app()->getLocale(), [$slug])[0];
    }

    private function text(User $user, string $slug): string
    {
        $guide = $this->library->find($slug);
        if ($guide === null) {
            return '';
        }
        $locale = app()->getLocale();
        $lines = [GuideLibrary::in($guide['title'], $locale, $slug)];
        $who = GuideLibrary::in($guide['who'], $locale, '');
        if (! $this->allowed($user, $guide)) {
            $lines[] = trim(__('ai.guide.no_access').' '.($who === '' ? '' : __('ai.guide.who', ['who' => $who])));
            $who = '';
        }
        $intro = GuideLibrary::in($guide['text'], $locale, '');
        if ($intro !== '') {
            $lines[] = $intro;
        }
        foreach (GuideLibrary::in($guide['steps'], $locale, []) as $i => $step) {
            $lines[] = ($i + 1).'. '.$step;
        }
        foreach (GuideLibrary::in($guide['notes'], $locale, []) as $i => $note) {
            $lines[] = ($i === 0 ? "\n".__('ai.guide.notes')."\n" : '').'- '.$note;
        }
        if ($who !== '') {
            $lines[] = "\n".__('ai.guide.who', ['who' => $who]);
        }

        return implode("\n", $lines);
    }

    /** @return list<string> */
    private function facts(User $user, string $slug): array
    {
        $guide = $this->library->find($slug);
        if ($guide === null) {
            return [];
        }
        $locale = app()->getLocale();
        $title = GuideLibrary::in($guide['title'], $locale, $slug);
        $who = GuideLibrary::in($guide['who'], $locale, '');
        $facts = ["[$title]".($who === '' ? '' : ' '.__('ai.guide.who', ['who' => $who]))];
        if ($guide['can'] !== null) {
            $facts[] = __($this->allowed($user, $guide) ? 'ai.guide.fact_allowed' : 'ai.guide.fact_denied', ['title' => $title]);
        }
        if (($intro = GuideLibrary::in($guide['text'], $locale, '')) !== '') {
            $facts[] = $intro;
        }

        // Steps share lines: the Vision Service takes at most 30 facts of 580 characters.
        $line = '';
        foreach (GuideLibrary::in($guide['steps'], $locale, []) as $i => $step) {
            $next = trim($line.' '.($i + 1).') '.$step);
            if (mb_strlen($next) > 560) {
                $facts[] = $line;
                $next = ($i + 1).') '.$step;
            }
            $line = $next;
        }
        if ($line !== '') {
            $facts[] = $line;
        }

        return [...$facts, ...array_map(fn (string $note) => __('ai.guide.notes').' '.$note, GuideLibrary::in($guide['notes'], $locale, []))];
    }

    /** @param  array{can: ?string, ...}  $guide */
    private function allowed(User $user, array $guide): bool
    {
        return $guide['can'] === null || Gate::forUser($user)->allows($guide['can']);
    }
}
