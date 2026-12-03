<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReceivingBundle extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_receiving_item_id',
        'bar_count',
        'weight',
    ];

    protected function casts(): array
    {
        return [
            'bar_count' => 'decimal:3',
            'weight' => 'decimal:3',
        ];
    }

    public function purchaseReceivingItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceivingItem::class);
    }
}
