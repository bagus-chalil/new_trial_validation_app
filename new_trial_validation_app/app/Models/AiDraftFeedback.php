<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One AI draft shown to a person and how they rated it (see the migration for why it is kept).
 *
 * @property int $id
 * @property string $kind
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $locale
 * @property string $facts_hash
 * @property list<string> $facts
 * @property string $draft_text
 * @property string|null $user_ref
 * @property int|null $rating
 * @property string|null $correction
 * @property string|null $rated_by_ref
 * @property string|null $rater_role
 * @property string|null $rater_department
 * @property Carbon|null $rated_at
 * @property Carbon|null $created_at
 */
#[Fillable(['kind', 'subject_type', 'subject_id', 'locale', 'facts_hash', 'facts', 'draft_text', 'user_ref', 'rating', 'correction', 'rated_by_ref', 'rater_role', 'rater_department', 'rated_at'])]
class AiDraftFeedback extends Model
{
    protected $table = 'ai_draft_feedback';

    const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'facts' => 'array',
            'rated_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
