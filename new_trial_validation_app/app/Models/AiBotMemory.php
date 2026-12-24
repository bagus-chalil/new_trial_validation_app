<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A question wording the bot learned to understand (see the migration): wording -> intent + params.
 *
 * @property int $id
 * @property string $question_key
 * @property string $question
 * @property string $locale
 * @property string $intent
 * @property array<string, mixed> $params
 * @property string $source
 * @property int $evidence
 * @property float $confidence
 * @property string $status
 * @property string|null $revoked_reason
 * @property int $used_count
 * @property Carbon|null $last_used_at
 * @property Carbon|null $learned_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 */
#[Fillable(['question_key', 'question', 'locale', 'intent', 'params', 'source', 'evidence', 'confidence', 'status', 'revoked_reason', 'used_count', 'last_used_at', 'learned_at', 'revoked_at'])]
class AiBotMemory extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    protected $table = 'ai_bot_memories';

    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'confidence' => 'float',
            'last_used_at' => 'datetime',
            'learned_at' => 'datetime',
            'revoked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
