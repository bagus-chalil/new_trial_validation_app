<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The IM rules pinned to one IPC batch at Startup; later IM revisions never change it. */
class ImSnapshot extends Model
{
    protected $table = 'ipc_batch_im_snapshots';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'effective_from' => 'date:Y-m-d', 'captured_at' => 'datetime'];
    }
}
