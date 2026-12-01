<?php

namespace App\Services\MasterData;

use App\Models\User;

/**
 * Who made a master-data change and from which app. The IPC app has no
 * Trial Validation account, so it sends its own user name over the internal API.
 */
final readonly class MasterActor
{
    public function __construct(
        public ?int $userId,
        public string $name,
        public string $sourceApp = 'trial',
        private ?string $recordSourceOverride = null,
    ) {}

    /** The iERP FG import (a human-run command in this app). */
    public static function ierp(): self
    {
        return new self(null, 'Import iERP', 'trial', 'ierp');
    }

    public static function fromUser(User $user): self
    {
        return new self($user->id, (string) $user->name, 'trial');
    }

    public static function ipc(string $name): self
    {
        $name = trim($name);

        return new self(null, $name !== '' ? mb_substr($name, 0, 120) : 'IPC', 'ipc');
    }

    /** Value for the `source` column of a row this actor creates. */
    public function recordSource(): string
    {
        return $this->recordSourceOverride ?? ($this->sourceApp === 'ipc' ? 'ipc_app' : 'manual');
    }
}
