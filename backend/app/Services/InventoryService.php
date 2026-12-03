<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\InventoryStock;

// Single choke point for every stock-changing operation (overview/05-inventory.md §19) —
// future features (transfer, adjustment, delivery) must call this instead of touching inventory_stocks directly.
class InventoryService
{
    public function increase(int $productId, int $warehouseId, float $quantity, string $type, string $referenceType, int $referenceId, ?string $note = null): void
    {
        $this->applyMovement($productId, $warehouseId, $quantity, $type, $referenceType, $referenceId, $note);
    }

    public function decrease(int $productId, int $warehouseId, float $quantity, string $type, string $referenceType, int $referenceId, ?string $note = null): void
    {
        $this->applyMovement($productId, $warehouseId, -$quantity, $type, $referenceType, $referenceId, $note);
    }

    private function applyMovement(int $productId, int $warehouseId, float $signedQuantity, string $type, string $referenceType, int $referenceId, ?string $note): void
    {
        $stock = InventoryStock::firstOrCreate(
            ['product_id' => $productId, 'warehouse_id' => $warehouseId],
            ['quantity' => 0]
        );
        $stock->increment('quantity', $signedQuantity);

        InventoryMovement::create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'type' => $type,
            'quantity' => $signedQuantity,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'note' => $note,
        ]);
    }
}
