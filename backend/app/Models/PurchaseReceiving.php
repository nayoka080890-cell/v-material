<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReceiving extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'purchase_order_id',
        'supplier_id',
        'warehouse_id',
        'received_date',
        'total_amount',
        'prepaid_amount',
        'payment_due_date',
        'notes',
    ];

    protected $appends = [
        'remaining_amount',
        'payment_status',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date:Y-m-d',
            'payment_due_date' => 'date:Y-m-d',
            'total_amount' => 'decimal:2',
            'prepaid_amount' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceivingItem::class);
    }

    // Task 21: các khoản thanh toán theo ledger mới được gắn trực tiếp vào Receiving này (ngoài prepaid_amount cũ).
    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function getRemainingAmountAttribute(): string
    {
        return bcsub((string) $this->total_amount, (string) $this->prepaid_amount, 2);
    }

    // overview/15-statuses.md §64: chưa thanh toán / đang thanh toán / đã thanh toán.
    public function getPaymentStatusAttribute(): string
    {
        if ((float) $this->prepaid_amount <= 0) {
            return 'unpaid';
        }

        if ((float) $this->prepaid_amount >= (float) $this->total_amount) {
            return 'paid';
        }

        return 'partial';
    }
}
