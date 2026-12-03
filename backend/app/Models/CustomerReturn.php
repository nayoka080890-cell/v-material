<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'customer_id',
        'warehouse_id',
        'return_date',
        'notes',
    ];

    protected $appends = [
        'total_amount',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'date:Y-m-d',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerReturnItem::class);
    }

    // overview §49: giá trị dùng làm cơ sở giảm công nợ / hoàn tiền cho lần trả hàng này.
    public function getTotalAmountAttribute(): string
    {
        $total = '0.00';
        foreach ($this->items as $item) {
            $total = bcadd($total, bcmul((string) $item->quantity, (string) $item->unit_price, 2), 2);
        }

        return $total;
    }
}
