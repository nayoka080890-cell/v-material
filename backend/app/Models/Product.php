<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => 'active',
        'product_type' => 'standard',
    ];

    protected $fillable = [
        'sku',
        'name',
        'category_id',
        'unit_id',
        'purchase_unit_id',
        'sale_unit_id',
        'product_type',
        'ton_profile_id',
        'based_on_product_id',
        'specification',
        'length',
        'width',
        'thickness',
        'weight',
        'purchase_price',
        'selling_price',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'length' => 'decimal:3',
            'width' => 'decimal:3',
            'thickness' => 'decimal:3',
            'weight' => 'decimal:3',
            'purchase_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    public function saleUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'sale_unit_id');
    }

    // tasks_addition/phase07/task_26.md — loại sóng của sản phẩm tôn sinh ra từ Gia công tôn.
    public function tonProfile(): BelongsTo
    {
        return $this->belongsTo(TonProfile::class);
    }

    // tasks_addition/phase07/task_26.md — Product nguồn mà sản phẩm này được cắt/cán sóng ra từ đó
    // (dùng để tìm-hoặc-tạo đúng Product đầu ra theo bộ Product nguồn + length + ton_profile_id).
    public function basedOnProduct(): BelongsTo
    {
        return $this->belongsTo(self::class, 'based_on_product_id');
    }

    public function cutVariants(): HasMany
    {
        return $this->hasMany(self::class, 'based_on_product_id');
    }

    public function unitConversions(): HasMany
    {
        return $this->hasMany(ProductUnitConversion::class);
    }
}
