import type { PurchaseOrderStatus } from '@/lib/master-data-types'

// overview/15-statuses.md section 63: Đã đặt / Đang nhận / Đã nhận, plus Đã hủy (Rule 15.1 prefers cancel over delete).
export const purchaseOrderStatusLabels: Record<PurchaseOrderStatus, string> = {
  ordered: 'Đã đặt',
  partially_received: 'Đang nhận',
  received: 'Đã nhận',
  cancelled: 'Đã hủy',
}

// ui-ux-rules.md Rule 16.1 semantic colors.
export const purchaseOrderStatusClassNames: Record<PurchaseOrderStatus, string> = {
  ordered: 'border-info text-info',
  partially_received: 'border-warning text-warning',
  received: 'border-success text-success',
  cancelled: 'border-neutral text-neutral',
}
