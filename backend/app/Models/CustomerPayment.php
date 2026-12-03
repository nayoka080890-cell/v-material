<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'customer_id',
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    // Task 20: 1 payment có thể được phân bổ cho nhiều Sales Order (chọn tay hoặc tự động theo nợ cũ nhất).
    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerPaymentAllocation::class);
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
