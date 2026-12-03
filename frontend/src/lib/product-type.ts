import type { ProductType } from '@/lib/master-data-types'

// overview/06-special-product-groups.md — Tôn/Sắt/Ván each have their own Purchase Receiving handling.
export const productTypeLabels: Record<ProductType, string> = {
  standard: 'Thường',
  ton: 'Tôn',
  sat: 'Sắt',
  van: 'Ván',
}
