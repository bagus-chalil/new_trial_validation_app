<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One thing the self-learning job (`ai:learn`) derived from the data. Phase 1
 * is shadow mode: lessons are stored but nothing shows or acts on them yet.
 *
 * @property int $id
 * @property string $kind
 * @property string $scope_key
 * @property array<string, mixed> $payload
 * @property int $sample_size
 * @property string $confidence
 * @property string $status
 * @property int $version
 * @property Carbon|null $learned_at
 * @property Carbon|null $revoked_at
 */
#[Fillable(['kind', 'scope_key', 'payload', 'sample_size', 'confidence', 'status', 'version', 'learned_at', 'revoked_at'])]
class AiLesson extends Model
{
    public const KIND_WEIGHING_BASELINE = 'weighing_baseline';

    public const KIND_WEIGHING_CONSISTENCY = 'weighing_consistency';

    public const KIND_NOT_OK_PATTERN = 'not_ok_pattern';

    public const KIND_STEP_DURATION = 'step_duration';

    /** Step durations of trials created before the data cohort cutoff; kept for comparison, read by no detector. */
    public const KIND_STEP_DURATION_LEGACY = 'step_duration_legacy';

    /** An open trial waiting longer than the p90 of past cases; revokes itself when the trial moves on. */
    public const KIND_STEP_ANOMALY = 'step_anomaly';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    protected $table = 'ai_lessons';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'learned_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
