import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Pencil, PackageCheck, Plus, Search, XCircle } from 'lucide-react'
import api from '@/lib/api'
import type { PurchaseOrder, PurchaseOrderStatus } from '@/lib/master-data-types'
import {
  purchaseOrderStatusClassNames,
  purchaseOrderStatusLabels,
} from '@/lib/purchase-order-status'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { formatMoney } from '@/utils/format'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'


function totalValue(po: PurchaseOrder): number {
  return (po.items ?? []).reduce((sum, item) => sum + Number(item.quantity) * Number(item.ordered_price), 0)
}

export function PurchaseOrdersPage() {
  const navigate = useNavigate()
  const [purchaseOrders, setPurchaseOrders] = useState<PurchaseOrder[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<PurchaseOrderStatus | 'all'>('all')
  const [cancelTarget, setCancelTarget] = useState<PurchaseOrder | null>(null)
  const [cancelReason, setCancelReason] = useState('')

  async function loadPurchaseOrders(searchTerm: string, status: PurchaseOrderStatus | 'all') {
    setIsLoading(true)
    try {
      const { data } = await api.get<PurchaseOrder[]>('/api/purchase-orders', {
        params: {
          ...(searchTerm ? { search: searchTerm } : {}),
          ...(status !== 'all' ? { status } : {}),
        },
      })
      setPurchaseOrders(data)
    } catch {
      toast.error('Không thể tải danh sách đơn đặt hàng.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    loadPurchaseOrders(debouncedSearch, statusFilter)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, statusFilter])

  async function handleCancel() {
    if (!cancelTarget) return
    try {
      await api.patch(`/api/purchase-orders/${cancelTarget.id}/cancel`, { reason: cancelReason || null })
      toast.success('Đã hủy đơn đặt hàng.')
      setCancelTarget(null)
      setCancelReason('')
      await loadPurchaseOrders(debouncedSearch, statusFilter)
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể hủy đơn đặt hàng.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
      setCancelTarget(null)
      setCancelReason('')
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Đơn đặt hàng mua</h1>
        <Button size="sm" onClick={() => navigate('/purchase-orders/create')}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="flex items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã đơn..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <Select
          value={statusFilter}
          onValueChange={(value) => setStatusFilter(value as PurchaseOrderStatus | 'all')}
        >
          <SelectTrigger className="w-48">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả trạng thái</SelectItem>
            {Object.entries(purchaseOrderStatusLabels).map(([value, label]) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Kho nhập</TableHead>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Nhà cung cấp</TableHead>
              <TableHead className="text-right">Số dòng hàng</TableHead>
              <TableHead className="text-right">Tổng tiền</TableHead>
              <TableHead className="text-right">Ngày</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && purchaseOrders.length === 0 && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  {debouncedSearch || statusFilter !== 'all'
                    ? 'Không tìm thấy đơn đặt hàng phù hợp.'
                    : 'Chưa có đơn đặt hàng nào.'}
                </TableCell>
              </TableRow>
            )}
            {purchaseOrders.map((po) => (
              <TableRow key={po.id}>
                <TableCell>{po.warehouse?.name ?? '—'}</TableCell>
                <TableCell className="font-mono text-xs">{po.code}</TableCell>
                <TableCell>{po.supplier?.name ?? '—'}</TableCell>
                <TableCell className="text-right">{po.items_count ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(totalValue(po))}</TableCell>
                <TableCell className="text-right">{po.expected_delivery_date ?? '—'}</TableCell>
                <TableCell className="text-center">
                  <Badge variant="outline" className={purchaseOrderStatusClassNames[po.status]}>
                    {purchaseOrderStatusLabels[po.status]}
                  </Badge>
                </TableCell>
                <TableCell className="flex justify-end gap-2">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    title="Xem / sửa"
                    onClick={() => navigate(`/purchase-orders/${po.id}`)}
                  >
                    <Pencil />
                  </Button>
                  {(po.status === 'ordered' || po.status === 'partially_received') && (
                    <Button
                      variant="outline"
                      size="icon-sm"
                      className="text-success hover:text-success-dark"
                      title="Nhận hàng"
                      onClick={() => navigate(`/purchase-receivings/create?purchase_order_id=${po.id}`)}
                    >
                      <PackageCheck />
                    </Button>
                  )}
                  {po.status === 'ordered' && (
                    <Button
                      variant="outline"
                      size="icon-sm"
                      className="text-destructive hover:text-destructive-dark"
                      title="Hủy đơn"
                      onClick={() => setCancelTarget(po)}
                    >
                      <XCircle />
                    </Button>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <AlertDialog
        open={!!cancelTarget}
        onOpenChange={(open) => {
          if (!open) {
            setCancelTarget(null)
            setCancelReason('')
          }
        }}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Hủy đơn đặt hàng "{cancelTarget?.code}"?</AlertDialogTitle>
            <AlertDialogDescription>Hành động này không thể hoàn tác.</AlertDialogDescription>
          </AlertDialogHeader>
          <div className="flex flex-col gap-2">
            <Label htmlFor="po-cancel-reason">Lý do hủy (tùy chọn)</Label>
            <Textarea
              id="po-cancel-reason"
              value={cancelReason}
              onChange={(e) => setCancelReason(e.target.value)}
            />
          </div>
          <AlertDialogFooter>
            <AlertDialogCancel>Đóng</AlertDialogCancel>
            <AlertDialogAction onClick={handleCancel}>Hủy đơn</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
