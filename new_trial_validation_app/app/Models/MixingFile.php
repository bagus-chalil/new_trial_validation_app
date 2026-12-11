<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Evidence file of a Mixing record (D8: batch record revision proof is
 * uploaded here, category `Revisi Batch Record`). Stored on the private
 * `local` disk under mixing/{id}/{file_name}, served through a policy-gated route.
 *
 * @property int $id
 * @property int $mixing_id
 * @property string $category
 * @property string $original_name
 * @property string $file_name
 * @property string $mime
 * @property int $size_bytes
 * @property string|null $caption
 * @property string $uploaded_by
 * @property int|null $deleted_by
 */
class MixingFile extends Model
{
    use SoftDeletes;

    public const CATEGORIES = ['BR Sebelum', 'BR Sesudah', 'Revisi Batch Record', 'Foto Proses', 'Hasil Uji', 'Lainnya'];

    /** Images / files RNI attaches to a "Need Revision RNI" comment (not offered in the PIE upload picker). */
    public const RNI_CATEGORY = 'Koreksi RNI';

    protected $table = 'vd_mixing_files';

    protected $guarded = [];
}
