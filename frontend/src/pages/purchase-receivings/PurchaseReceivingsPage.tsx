import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Eye, Search } from 'lucide-react'
import api from '@/lib/api'
import type { PaymentStatus, PurchaseReceiving, Supplier } from '@/lib/master-data-types'
import { paymentStatusClassNames, paymentStatusLabels } from '@/lib/purchase-receiving-status'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

import { formatMoney } from '@/utils/format'

export function PurchaseReceivingsPage() {
  const navigate = useNavigate()
  const [receivings, setReceivings] = useState<PurchaseReceiving[]>([])
  const [suppliers, setSuppliers] = useState<Supplier[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [supplierFilter, setSupplierFilter] = useState('all')
  const [paymentStatusFilter, setPaymentStatusFilter] = useState<PaymentStatus | 'all'>('all')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')

  useEffect(() => {
    api
      .get<Supplier[]>('/api/suppliers', { params: { status: 'active' } })
      .then(({ data }) => setSuppliers(data))
      .catch(() => toast.error('Không thể tải danh sách nhà cung cấp.'))
  }, [])

  async function loadReceivings() {
    setIsLoading(true)
    try {
      const { data } = await api.get<PurchaseReceiving[]>('/api/purchase-receivings', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(supplierFilter !== 'all' ? { supplier_id: supplierFilter } : {}),
          ...(paymentStatusFilter !== 'all' ? { payment_status: paymentStatusFilter } : {}),
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      })
      setReceivings(data)
    } catch {
      toast.error('Không thể tải lịch sử nhập hàng.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    loadReceivings()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, supplierFilter, paymentStatusFilter, dateFrom, dateTo])

  const hasFilter =
    debouncedSearch || supplierFilter !== 'all' || paymentStatusFilter !== 'all' || dateFrom || dateTo

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Lịch sử nhập hàng</h1>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã phiếu nhập..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <Select value={supplierFilter} onValueChange={setSupplierFilter}>
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Nhà cung cấp" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả nhà cung cấp</SelectItem>
            {suppliers.map((s) => (
              <SelectItem key={s.id} value={String(s.id)}>
                {s.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select
          value={paymentStatusFilter}
          onValueChange={(value) => setPaymentStatusFilter(value as PaymentStatus | 'all')}
        >
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Trạng thái thanh toán" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả trạng thái</SelectItem>
            {Object.entries(paymentStatusLabels).map(([value, label]) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Input type="date" className="w-40" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
        <span className="text-muted-foreground text-sm">đến</span>
        <Input type="date" className="w-40" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Đơn đặt hàng</TableHead>
              <TableHead>Nhà cung cấp</TableHead>
              <TableHead>Ngày nhận</TableHead>
              <TableHead className="text-right">Tổng tiền</TableHead>
              <TableHead className="text-right">Đã trả trước</TableHead>
              <TableHead className="text-right">Còn phải trả</TableHead>
              <TableHead className="text-right">Hạn thanh toán</TableHead>
              <TableHead className="w-[100px] text-center">Thanh toán</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && receivings.length === 0 && (
              <TableRow>
                <TableCell colSpan={10} className="text-center text-muted-foreground">
                  {hasFilter ? 'Không tìm thấy phiếu nhập phù hợp.' : 'Chưa có phiếu nhập hàng nào.'}
                </TableCell>
              </TableRow>
            )}
            {receivings.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-mono text-xs">{r.code}</TableCell>
                <TableCell className="font-mono text-xs">{r.purchase_order?.code ?? '—'}</TableCell>
                <TableCell>{r.supplier?.name ?? '—'}</TableCell>
                <TableCell>{r.received_date}</TableCell>
                <TableCell className="text-right">{formatMoney(r.total_amount)}</TableCell>
                <TableCell className="text-right">{formatMoney(r.prepaid_amount)}</TableCell>
                <TableCell className="text-right">{formatMoney(r.remaining_amount)}</TableCell>
                <TableCell className="text-right">{r.payment_due_date ?? '—'}</TableCell>
                <TableCell className="text-center">
                  <Badge variant="outline" className={paymentStatusClassNames[r.payment_status]}>
                    {paymentStatusLabels[r.payment_status]}
                  </Badge>
                </TableCell>
                <TableCell className="text-right">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    title="Xem chi tiết"
                    onClick={() => navigate(`/purchase-receivings/${r.id}`)}
                  >
                    <Eye />
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
