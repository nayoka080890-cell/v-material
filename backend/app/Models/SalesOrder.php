<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'customer_id',
        'status',
        'notes',
    ];

    // Eloquent doesn't apply the DB column default in-memory right after create(), set it here too.
    protected $attributes = [
        'status' => 'pending',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    // Task 20: lịch sử phân bổ thanh toán cho đơn này (dùng để tính remaining debt theo order).
    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(CustomerPaymentAllocation::class);
    }

    // Tổng tiền hóa đơn = sum(quantity * selling_price - discount) từng dòng. Dùng chung công thức với
    // CustomerPaymentController@salesOrderTotal để khớp số công nợ khi thanh toán ngay lúc lập phiếu bán.
    public function totalAmount(): string
    {
        $total = '0.00';
        foreach ($this->items as $item) {
            $lineTotal = bcsub(
                bcmul((string) $item->quantity, (string) $item->selling_price, 2),
                (string) $item->discount,
                2
            );
            $total = bcadd($total, $lineTotal, 2);
        }

        return $total;
    }
}
