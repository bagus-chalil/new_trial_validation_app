<?php

namespace App\Services\Ai\Bot\Forms;

use RuntimeException;

/** The answer fits several things: show them as buttons instead of guessing. */
class ChooseOption extends RuntimeException
{
    /** @param  list<array{value: string, label: string}>  $options */
    public function __construct(public readonly array $options)
    {
        parent::__construct('several options fit');
    }
}
