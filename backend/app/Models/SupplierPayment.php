<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'supplier_id',
        'amount',
        'payment_date',
        'method',
        'notes',
    ];

    protected $appends = [
        'allocated_amount',
        'unallocated_amount',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date:Y-m-d',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    // Task 21: 1 payment có thể được phân bổ (tay hoặc tự động theo nợ cũ nhất) cho nhiều PO/Receiving.
    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function getAllocatedAmountAttribute(): string
    {
        return bcadd((string) $this->allocations()->sum('amount'), '0', 2);
    }

    public function getUnallocatedAmountAttribute(): string
    {
        return bcsub((string) $this->amount, $this->getAllocatedAmountAttribute(), 2);
    }
}
