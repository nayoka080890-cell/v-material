<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventorySource extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => 'active',
    ];

    protected $fillable = [
        'code',
        'product_id',
        'warehouse_id',
        'purchase_receiving_item_id',
        'parent_source_id',
        'original_length',
        'original_weight',
        'remaining_length',
        'purchase_price_per_kg',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'original_length' => 'decimal:3',
            'original_weight' => 'decimal:3',
            'remaining_length' => 'decimal:3',
            'purchase_price_per_kg' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function purchaseReceivingItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceivingItem::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_source_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_source_id');
    }
}
