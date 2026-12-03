import type { InventoryMovementType } from '@/lib/master-data-types'

// Task 24 / overview §55: nhãn tiếng Việt cho từng loại giao dịch làm thay đổi tồn kho.
export const inventoryMovementTypeLabels: Record<InventoryMovementType, string> = {
  purchase_receiving: 'Nhập hàng',
  delivery: 'Giao hàng (xuất)',
  warehouse_transfer: 'Chuyển kho',
  inventory_adjustment: 'Điều chỉnh tồn kho',
  customer_return: 'Khách trả hàng (nhập)',
  ton_processing: 'Gia công tôn',
}
