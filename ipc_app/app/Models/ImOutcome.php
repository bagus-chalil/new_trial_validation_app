<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImOutcome extends Model
{
    public const PASS = 'pass';

    public const FAIL = 'fail';

    public const REVIEW = 'review';

    protected $table = 'ipc_batch_im_outcomes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['evaluated_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    /** A confirmation counts only while the computed outcome is still the one it was given for. */
    public function isConfirmed(): bool
    {
        return $this->confirmed_decision !== null && $this->confirmed_for_outcome === $this->outcome;
    }

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
