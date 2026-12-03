<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An FG Batch Number imported from iERP. One FG batch can have many IPC runs (ipc_batches). */
class FgBatch extends Model
{
    protected $table = 'ipc_fg_batches';

    protected $fillable = ['fg_code', 'fg_batch_no', 'qty', 'batch_date', 'source_file', 'imported_by'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'batch_date' => 'date:Y-m-d'];
    }

    public function runs()
    {
        return $this->hasMany(IpcBatch::class, 'fg_batch_id');
    }
}
