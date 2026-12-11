<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $case_id
 * @property string $kind formula | npd
 * @property string $stored_name
 * @property string $file_name
 * @property Carbon|null $doc_date
 * @property Carbon|null $cosmax_signed_at
 * @property Carbon|null $client_signed_at
 * @property array<int, string>|null $lab_numbers
 * @property Carbon|null $deleted_at
 *
 * A signed Formula Confirmation or NPD Confirmation PDF on a Product Journey.
 */
class JourneyDocument extends Model
{
    public const KINDS = ['formula' => 'FR.MKT.038', 'npd' => 'FR.MKT.012'];

    protected $table = 'vd_journey_documents';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'cosmax_signed_at' => 'date',
            'client_signed_at' => 'date',
            'lab_numbers' => 'array',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ValidationCase, $this> */
    public function validationCase(): BelongsTo
    {
        return $this->belongsTo(ValidationCase::class, 'case_id');
    }
}
