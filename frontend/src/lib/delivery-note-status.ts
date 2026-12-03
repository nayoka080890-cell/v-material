import type { DeliveryNoteStatus } from '@/lib/master-data-types'

// overview/09-delivery.md §40 + task 18: pending (chưa giảm tồn) -> confirmed (đã giảm tồn), hoặc cancelled
// (chỉ khi còn pending). Không có trạng thái "đang giao" riêng vì hệ thống chỉ có 2 bước tạo/xác nhận.
export const deliveryNoteStatusLabels: Record<DeliveryNoteStatus, string> = {
  pending: 'Chờ giao',
  confirmed: 'Đã giao',
  cancelled: 'Đã hủy',
}

// ui-ux-rules.md Rule 16.1 semantic colors.
export const deliveryNoteStatusClassNames: Record<DeliveryNoteStatus, string> = {
  pending: 'border-info text-info',
  confirmed: 'border-success text-success',
  cancelled: 'border-neutral text-neutral',
}
