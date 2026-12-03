<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReceivingItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_receiving_id',
        'purchase_order_item_id',
        'product_id',
        'unit_id',
        'received_quantity',
        'pricing_quantity',
        'actual_price',
        'line_amount',
    ];

    protected function casts(): array
    {
        return [
            'received_quantity' => 'decimal:3',
            'pricing_quantity' => 'decimal:3',
            'actual_price' => 'decimal:2',
            'line_amount' => 'decimal:2',
        ];
    }

    public function purchaseReceiving(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceiving::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    // Tôn: each coil received on this line (overview/06-special-product-groups.md §22.1).
    public function coils(): HasMany
    {
        return $this->hasMany(InventorySource::class);
    }

    // Sắt: each bundle received on this line (§26.1).
    public function bundles(): HasMany
    {
        return $this->hasMany(PurchaseReceivingBundle::class);
    }
}
