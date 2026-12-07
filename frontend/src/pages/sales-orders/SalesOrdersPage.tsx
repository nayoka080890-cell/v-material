import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Pencil, Plus, ReceiptText, Search, XCircle } from 'lucide-react'
import api from '@/lib/api'
import type { SalesOrder, SalesOrderStatus } from '@/lib/master-data-types'
import {
  salesOrderStatusClassNames,
  salesOrderStatusLabels,
} from '@/lib/sales-order-status'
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

import { formatMoney } from '@/utils/format'

function totalValue(so: SalesOrder): number {
  return (so.items ?? []).reduce(
    (sum, item) => sum + (Number(item.quantity) * Number(item.selling_price) - Number(item.discount || 0)),
    0
  )
}

function formatLocalDate(date: Date): string {
  return [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
  ].join('-')
}

export function SalesOrdersPage() {
  const navigate = useNavigate()
  const requestId = useRef(0)
  const [salesOrders, setSalesOrders] = useState<SalesOrder[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [customerSearch, setCustomerSearch] = useState('')
  const [debouncedCustomerSearch, setDebouncedCustomerSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<SalesOrderStatus | 'all'>('all')
  const [defaultDates] = useState(() => {
    const today = new Date()
    const yesterday = new Date(today)
    yesterday.setDate(yesterday.getDate() - 1)
    return { from: formatLocalDate(yesterday), to: formatLocalDate(today) }
  })
  const [dateFrom, setDateFrom] = useState(defaultDates.from)
  const [dateTo, setDateTo] = useState(defaultDates.to)
  const [refreshVersion, setRefreshVersion] = useState(0)
  const [cancelTarget, setCancelTarget] = useState<SalesOrder | null>(null)
  const [cancelReason, setCancelReason] = useState('')

  async function loadSalesOrders() {
    const currentRequest = ++requestId.current
    setIsLoading(true)
    try {
      const { data } = await api.get<SalesOrder[]>('/api/sales-orders', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(debouncedCustomerSearch ? { customer_search: debouncedCustomerSearch } : {}),
          ...(statusFilter !== 'all' ? { status: statusFilter } : {}),
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      })
      if (currentRequest === requestId.current) setSalesOrders(data)
    } catch {
      if (currentRequest === requestId.current) toast.error('Không thể tải danh sách đơn bán hàng.')
    } finally {
      if (currentRequest === requestId.current) setIsLoading(false)
    }
  }

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedCustomerSearch(customerSearch), 300)
    return () => clearTimeout(timeout)
  }, [customerSearch])

  useEffect(() => {
    const activeRequestId = requestId
    loadSalesOrders()
    return () => { activeRequestId.current++ }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, debouncedCustomerSearch, statusFilter, dateFrom, dateTo, refreshVersion])

  async function handleCancel() {
    if (!cancelTarget) return
    try {
      await api.patch(`/api/sales-orders/${cancelTarget.id}/cancel`, { reason: cancelReason || null })
      toast.success('Đã hủy đơn bán hàng.')
      setCancelTarget(null)
      setCancelReason('')
      setRefreshVersion((version) => version + 1)
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể hủy đơn bán hàng.')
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
        <h1 className="text-page-title font-semibold">Đơn bán hàng</h1>
        <Button size="sm" onClick={() => navigate('/sales-orders/create')}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã đơn..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            aria-label="Tìm theo tên khách hàng"
            placeholder="Tìm theo tên khách hàng..."
            className="pl-8"
            value={customerSearch}
            onChange={(e) => setCustomerSearch(e.target.value)}
          />
        </div>
        <Select
          value={statusFilter}
          onValueChange={(value) => setStatusFilter(value as SalesOrderStatus | 'all')}
        >
          <SelectTrigger className="w-48">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả trạng thái</SelectItem>
            {Object.entries(salesOrderStatusLabels).map(([value, label]) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Label htmlFor="so-date-from">Từ ngày</Label>
        <Input id="so-date-from" type="date" className="w-40" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
        <Label htmlFor="so-date-to">Đến ngày</Label>
        <Input id="so-date-to" type="date" className="w-40" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Khách hàng</TableHead>
              <TableHead className="text-right">Số dòng hàng</TableHead>
              <TableHead className="text-right">Tổng tiền</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && salesOrders.length === 0 && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  {debouncedSearch || debouncedCustomerSearch || statusFilter !== 'all' || dateFrom || dateTo
                    ? 'Không tìm thấy đơn bán hàng phù hợp.'
                    : 'Chưa có đơn bán hàng nào.'}
                </TableCell>
              </TableRow>
            )}
            {salesOrders.map((so) => (
              <TableRow key={so.id}>
                <TableCell className="font-mono text-xs">{so.code}</TableCell>
                <TableCell>{so.customer?.name ?? '—'}</TableCell>
                <TableCell className="text-right">{so.items_count ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(totalValue(so))}</TableCell>
                <TableCell className="text-center">
                  <Badge variant="outline" className={salesOrderStatusClassNames[so.status]}>
                    {salesOrderStatusLabels[so.status]}
                  </Badge>
                </TableCell>
                <TableCell className="flex justify-end gap-2">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    title="Xem / sửa"
                    onClick={() => navigate(`/sales-orders/${so.id}`)}
                  >
                    <Pencil />
                  </Button>
                  <Button
                    variant="outline"
                    size="icon-sm"
                    title="Xuất hóa đơn"
                    onClick={() => navigate(`/sales-orders/${so.id}/issue`)}
                  >
                    <ReceiptText />
                  </Button>
                  {so.status === 'pending' && (
                    <Button
                      variant="outline"
                      size="icon-sm"
                      className="text-destructive hover:text-destructive-dark"
                      title="Hủy đơn"
                      onClick={() => setCancelTarget(so)}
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
            <AlertDialogTitle>Hủy đơn bán hàng "{cancelTarget?.code}"?</AlertDialogTitle>
            <AlertDialogDescription>Hành động này không thể hoàn tác.</AlertDialogDescription>
          </AlertDialogHeader>
          <div className="flex flex-col gap-2">
            <Label htmlFor="so-cancel-reason">Lý do hủy (tùy chọn)</Label>
            <Textarea
              id="so-cancel-reason"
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
