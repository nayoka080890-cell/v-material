<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TonProcessing extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'source_inventory_source_id',
        'output_product_id',
        'output_inventory_source_id',
        'quantity_consumed',
        'quantity_produced',
        'length_per_sheet',
        'sheet_count',
        'ton_profile_id',
        'processed_date',
        'notes',
        'status',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'quantity_consumed' => 'decimal:3',
            'quantity_produced' => 'decimal:3',
            'length_per_sheet' => 'decimal:3',
            'processed_date' => 'date:Y-m-d',
            'cancelled_at' => 'datetime',
        ];
    }

    public function sourceInventorySource(): BelongsTo
    {
        return $this->belongsTo(InventorySource::class, 'source_inventory_source_id');
    }

    public function outputInventorySource(): BelongsTo
    {
        return $this->belongsTo(InventorySource::class, 'output_inventory_source_id');
    }

    public function outputProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'output_product_id');
    }

    public function tonProfile(): BelongsTo
    {
        return $this->belongsTo(TonProfile::class);
    }
}
