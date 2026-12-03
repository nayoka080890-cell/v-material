import type { SalesOrderStatus } from '@/lib/master-data-types'

// Task 14: pending/cancelled for now. Task 18 (Delivery Note) will extend this with
// partially_delivered/completed once Sales Order <-> Delivery linkage exists.
export const salesOrderStatusLabels: Record<SalesOrderStatus, string> = {
  pending: 'Thành công',
  cancelled: 'Đã hủy',
}

// ui-ux-rules.md Rule 16.1 semantic colors.
export const salesOrderStatusClassNames: Record<SalesOrderStatus, string> = {
  pending: 'border-success text-success',
  cancelled: 'border-neutral text-neutral',
}
