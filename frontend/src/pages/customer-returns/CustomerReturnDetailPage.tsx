import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import api from '@/lib/api'
import type { CustomerReturn } from '@/lib/master-data-types'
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

export function CustomerReturnDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [customerReturn, setCustomerReturn] = useState<CustomerReturn | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  useEffect(() => {
    api
      .get<CustomerReturn>(`/api/customer-returns/${id}`)
      .then(({ data }) => setCustomerReturn(data))
      .catch(() => toast.error('Không thể tải phiếu trả hàng.'))
      .finally(() => setIsLoading(false))
  }, [id])

  if (isLoading) {
    return <p className="text-muted-foreground">Đang tải...</p>
  }

  if (!customerReturn) {
    return <p className="text-muted-foreground">Không tìm thấy phiếu trả hàng.</p>
  }

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Trả hàng {customerReturn.code}</h1>

      <div className="grid grid-cols-3 gap-4 text-sm">
        <div>
          <p className="text-muted-foreground">Khách hàng</p>
          <p>{customerReturn.customer?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Kho nhận</p>
          <p>{customerReturn.warehouse?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Ngày trả</p>
          <p>{customerReturn.return_date}</p>
        </div>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Sản phẩm</TableHead>
              <TableHead>Đơn vị</TableHead>
              <TableHead className="text-right">Số lượng</TableHead>
              <TableHead className="text-right">Đơn giá</TableHead>
              <TableHead>Nguồn mới tạo</TableHead>
              <TableHead className="text-right">Thành tiền</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(customerReturn.items ?? []).map((item) => (
              <TableRow key={item.id}>
                <TableCell>
                  {item.product?.sku} — {item.product?.name}
                  {item.original_inventory_source && (
                    <p className="mt-1 text-xs text-muted-foreground">
                      Tham khảo từ cuộn: {item.original_inventory_source.code}
                    </p>
                  )}
                </TableCell>
                <TableCell>{item.unit?.symbol ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(item.quantity)}</TableCell>
                <TableCell className="text-right">{formatMoney(item.unit_price)}</TableCell>
                <TableCell className="text-muted-foreground">
                  {item.product?.product_type === 'ton' ? 'Đã tạo cuộn mới (RT...)' : '—'}
                </TableCell>
                <TableCell className="text-right">
                  {formatMoney(Number(item.quantity) * Number(item.unit_price))}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <div className="flex flex-col items-end gap-1 text-sm">
        <p>
          Tổng giá trị trả hàng: <strong>{formatMoney(customerReturn.total_amount)}</strong>
        </p>
        {customerReturn.notes && <p className="text-muted-foreground">Ghi chú: {customerReturn.notes}</p>}
      </div>

      <div className="flex justify-end">
        <Button variant="outline" onClick={() => navigate('/customer-returns')}>
          Quay lại danh sách
        </Button>
      </div>
    </div>
  )
}
