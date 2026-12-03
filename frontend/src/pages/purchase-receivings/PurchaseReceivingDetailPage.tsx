import { Fragment, useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import api from '@/lib/api'
import type { PurchaseReceiving } from '@/lib/master-data-types'
import { paymentStatusClassNames, paymentStatusLabels } from '@/lib/purchase-receiving-status'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

import { formatMoney } from '@/utils/format'

export function PurchaseReceivingDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [receiving, setReceiving] = useState<PurchaseReceiving | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  useEffect(() => {
    api
      .get<PurchaseReceiving>(`/api/purchase-receivings/${id}`)
      .then(({ data }) => setReceiving(data))
      .catch(() => toast.error('Không thể tải phiếu nhập hàng.'))
      .finally(() => setIsLoading(false))
  }, [id])

  if (isLoading) {
    return <p className="text-muted-foreground">Đang tải...</p>
  }

  if (!receiving) {
    return <p className="text-muted-foreground">Không tìm thấy phiếu nhập hàng.</p>
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Phiếu nhập hàng {receiving.code}</h1>
        <Badge variant="outline" className={paymentStatusClassNames[receiving.payment_status]}>
          {paymentStatusLabels[receiving.payment_status]}
        </Badge>
      </div>

      <div className="grid grid-cols-4 gap-4 text-sm">
        <div>
          <p className="text-muted-foreground">Đơn đặt hàng</p>
          <p className="font-mono">{receiving.purchase_order?.code ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Nhà cung cấp</p>
          <p>{receiving.supplier?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Kho nhập</p>
          <p>{receiving.warehouse?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Ngày nhận</p>
          <p>{receiving.received_date}</p>
        </div>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Sản phẩm</TableHead>
              <TableHead>Đơn vị</TableHead>
              <TableHead className="text-right">SL nhận (tồn kho)</TableHead>
              <TableHead className="text-right">SL tính giá</TableHead>
              <TableHead className="text-right">Đơn giá</TableHead>
              <TableHead className="text-right">Thành tiền</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(receiving.items ?? []).map((item) => (
              <Fragment key={item.id}>
                <TableRow>
                  <TableCell>
                    {item.product?.sku} — {item.product?.name}
                  </TableCell>
                  <TableCell>{item.unit?.symbol ?? '—'}</TableCell>
                  <TableCell className="text-right">{formatMoney(item.received_quantity)}</TableCell>
                  <TableCell className="text-right">
                    {item.pricing_quantity ? formatMoney(item.pricing_quantity) : '—'}
                  </TableCell>
                  <TableCell className="text-right">{formatMoney(item.actual_price)}</TableCell>
                  <TableCell className="text-right">{formatMoney(item.line_amount)}</TableCell>
                </TableRow>
                {item.coils && item.coils.length > 0 && (
                  <TableRow>
                    <TableCell colSpan={6} className="bg-muted/30">
                      <p className="mb-1 text-xs font-medium text-muted-foreground">Chi tiết từng cuộn</p>
                      <div className="flex flex-col gap-1">
                        {item.coils.map((coil) => (
                          <p key={coil.id} className="text-xs">
                            {coil.code}: dài {formatMoney(coil.original_length)}m (còn {formatMoney(coil.remaining_length)}m) —
                            nặng {formatMoney(coil.original_weight)}kg
                          </p>
                        ))}
                      </div>
                    </TableCell>
                  </TableRow>
                )}
                {item.bundles && item.bundles.length > 0 && (
                  <TableRow>
                    <TableCell colSpan={6} className="bg-muted/30">
                      <p className="mb-1 text-xs font-medium text-muted-foreground">Chi tiết từng bó</p>
                      <div className="flex flex-col gap-1">
                        {item.bundles.map((bundle) => (
                          <p key={bundle.id} className="text-xs">
                            {formatMoney(bundle.bar_count)} cây — nặng {formatMoney(bundle.weight)}kg
                          </p>
                        ))}
                      </div>
                    </TableCell>
                  </TableRow>
                )}
              </Fragment>
            ))}
          </TableBody>
        </Table>
      </div>

      <div className="flex flex-col items-end gap-1 text-sm">
        <p>
          Tổng tiền hàng: <strong>{formatMoney(receiving.total_amount)}</strong>
        </p>
        <p>Đã trả trước: {formatMoney(receiving.prepaid_amount)}</p>
        <p>
          Còn phải trả: <strong>{formatMoney(receiving.remaining_amount)}</strong>
        </p>
        {receiving.payment_due_date && <p>Hạn thanh toán tiếp theo: {receiving.payment_due_date}</p>}
        {receiving.notes && <p className="text-muted-foreground">Ghi chú: {receiving.notes}</p>}
      </div>

      <div className="flex justify-end">
        <Button variant="outline" onClick={() => navigate('/purchase-receivings')}>
          Quay lại danh sách
        </Button>
      </div>
    </div>
  )
}
