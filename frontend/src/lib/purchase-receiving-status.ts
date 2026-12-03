import type { PaymentStatus } from '@/lib/master-data-types'

// overview/15-statuses.md §64: Chưa thanh toán / Đang thanh toán / Đã thanh toán.
export const paymentStatusLabels: Record<PaymentStatus, string> = {
  unpaid: 'Chưa thanh toán',
  partial: 'Đang thanh toán',
  paid: 'Đã thanh toán',
}

// ui-ux-rules.md Rule 16.1 semantic colors.
export const paymentStatusClassNames: Record<PaymentStatus, string> = {
  unpaid: 'border-danger text-danger',
  partial: 'border-warning text-warning',
  paid: 'border-success text-success',
}
