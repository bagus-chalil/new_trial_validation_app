<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ipc_batch_im_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
