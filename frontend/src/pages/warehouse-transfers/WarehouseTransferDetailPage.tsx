import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import api from '@/lib/api'
import type { WarehouseTransfer } from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

export function WarehouseTransferDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [transfer, setTransfer] = useState<WarehouseTransfer | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  useEffect(() => {
    api
      .get<WarehouseTransfer>(`/api/warehouse-transfers/${id}`)
      .then(({ data }) => setTransfer(data))
      .catch(() => toast.error('Không thể tải phiếu chuyển kho.'))
      .finally(() => setIsLoading(false))
  }, [id])

  if (isLoading) {
    return <p className="text-muted-foreground">Đang tải...</p>
  }

  if (!transfer) {
    return <p className="text-muted-foreground">Không tìm thấy phiếu chuyển kho.</p>
  }

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Phiếu chuyển kho {transfer.code}</h1>

      <div className="grid grid-cols-4 gap-4 text-sm">
        <div>
          <p className="text-muted-foreground">Từ kho</p>
          <p>{transfer.from_warehouse?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Đến kho</p>
          <p>{transfer.to_warehouse?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Ngày chuyển</p>
          <p>{transfer.transferred_date}</p>
        </div>
        {transfer.notes && (
          <div>
            <p className="text-muted-foreground">Ghi chú</p>
            <p>{transfer.notes}</p>
          </div>
        )}
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Sản phẩm</TableHead>
              <TableHead>Cuộn</TableHead>
              <TableHead className="text-right">Số lượng</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(transfer.items ?? []).map((item) => (
              <TableRow key={item.id}>
                <TableCell>
                  {item.product?.sku} — {item.product?.name}
                </TableCell>
                <TableCell className="font-mono text-xs">{item.inventory_source?.code ?? '—'}</TableCell>
                <TableCell className="text-right">{item.quantity}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <div className="flex justify-end">
        <Button variant="outline" onClick={() => navigate('/warehouse-transfers')}>
          Quay lại danh sách
        </Button>
      </div>
    </div>
  )
}
