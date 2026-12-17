<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $po_no
 * @property Carbon|null $po_date
 * @property string $vendor_name
 * @property string $currency
 * @property string $tax_percent
 * @property string $discount
 * @property string $discount_type 'pct' or 'amount'
 * @property bool $use_signature
 * @property int|null $deleted_by
 */
class PurchaseOrder extends Model
{
    use SoftDeletes;

    protected $table = 'pm_purchase_orders';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'po_date' => 'date',
            'tax_percent' => 'decimal:2',
            'discount' => 'decimal:2',
            'use_signature' => 'boolean',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Same order as the Project Tracking app: the discount comes off the sub
     * total first, tax is then charged on what is left.
     *
     * @return array{sub: float, disc: float, tax: float, total: float}
     */
    public function totals(): array
    {
        $sub = 0.0;
        foreach ($this->items as $item) {
            $sub += (float) $item->qty * (float) $item->unit_price;
        }

        $raw = max(0.0, (float) $this->discount);
        $disc = $this->discount_type === 'amount'
            ? min($sub, $raw)
            : round($sub * min(100.0, $raw) / 100);
        $afterDisc = max(0.0, $sub - $disc);
        $tax = round($afterDisc * (float) $this->tax_percent / 100);

        return ['sub' => $sub, 'disc' => $disc, 'tax' => $tax, 'total' => $afterDisc + $tax];
    }
}
