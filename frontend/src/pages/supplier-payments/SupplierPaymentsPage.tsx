import { useEffect, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import type {
  Supplier,
  SupplierPayableSummary,
  SupplierPayment,
  SupplierPurchaseOrderDeposit,
  SupplierReceivingDebt,
} from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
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
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

import { formatMoney } from '@/utils/format'

const methodLabels: Record<string, string> = {
  cash: 'Tiền mặt',
  bank_transfer: 'Chuyển khoản',
}

interface CreatePaymentDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  suppliers: Supplier[]
  defaultSupplierId: string
  onSaved: () => Promise<void>
}

function CreatePaymentDialog({ open, onOpenChange, suppliers, defaultSupplierId, onSaved }: CreatePaymentDialogProps) {
  const [supplierId, setSupplierId] = useState('')
  const [amount, setAmount] = useState('')
  const [paymentDate, setPaymentDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [method, setMethod] = useState('cash')
  const [notes, setNotes] = useState('')
  const [receivings, setReceivings] = useState<SupplierReceivingDebt[]>([])
  const [purchaseOrders, setPurchaseOrders] = useState<SupplierPurchaseOrderDeposit[]>([])
  // Task 21: nhân viên có thể chọn tay phân bổ cho từng Receiving (đã nhận hàng) hoặc đặt cọc theo PO
  // (chưa nhận hàng). Để trống thì phần đó tự động chảy vào Receiving nợ cũ nhất (BR-017 áp dụng tương tự).
  const [receivingAllocations, setReceivingAllocations] = useState<Record<number, string>>({})
  const [poAllocations, setPoAllocations] = useState<Record<number, string>>({})
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (!open) {
      setAmount('')
      setPaymentDate(new Date().toISOString().slice(0, 10))
      setMethod('cash')
      setNotes('')
      setReceivings([])
      setPurchaseOrders([])
      setReceivingAllocations({})
      setPoAllocations({})
      setErrors({})
      return
    }
    setSupplierId(defaultSupplierId && defaultSupplierId !== 'all' ? defaultSupplierId : '')
  }, [open, defaultSupplierId])

  useEffect(() => {
    if (!open || !supplierId) {
      setReceivings([])
      setPurchaseOrders([])
      setReceivingAllocations({})
      setPoAllocations({})
      return
    }
    api
      .get<SupplierReceivingDebt[]>('/api/supplier-payments/receivings', { params: { supplier_id: supplierId } })
      .then(({ data }) => {
        setReceivings(data.filter((r) => Number(r.remaining_amount) > 0))
        setReceivingAllocations({})
      })
      .catch(() => toast.error('Không thể tải công nợ theo phiếu nhận hàng.'))
    api
      .get<SupplierPurchaseOrderDeposit[]>('/api/supplier-payments/purchase-orders', { params: { supplier_id: supplierId } })
      .then(({ data }) => {
        setPurchaseOrders(data.filter((po) => Number(po.remaining_estimate) > 0))
        setPoAllocations({})
      })
      .catch(() => toast.error('Không thể tải danh sách đơn đặt hàng.'))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, supplierId])

  const receivingAllocatedTotal = Object.values(receivingAllocations).reduce((sum, v) => sum + (Number(v) || 0), 0)
  const poAllocatedTotal = Object.values(poAllocations).reduce((sum, v) => sum + (Number(v) || 0), 0)
  const unallocated = Math.max(0, (Number(amount) || 0) - receivingAllocatedTotal - poAllocatedTotal)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const allocations = [
      ...Object.entries(receivingAllocations)
        .filter(([, value]) => Number(value) > 0)
        .map(([id, value]) => ({ purchase_receiving_id: Number(id), amount: value })),
      ...Object.entries(poAllocations)
        .filter(([, value]) => Number(value) > 0)
        .map(([id, value]) => ({ purchase_order_id: Number(id), amount: value })),
    ]

    try {
      await api.post('/api/supplier-payments', {
        supplier_id: Number(supplierId),
        amount,
        payment_date: paymentDate,
        method: method || null,
        notes: notes || null,
        ...(allocations.length > 0 ? { allocations } : {}),
      })
      toast.success('Đã ghi nhận thanh toán.')
      onOpenChange(false)
      await onSaved()
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
        toast.error('Dữ liệu chưa hợp lệ, vui lòng kiểm tra lại.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>Ghi nhận thanh toán cho nhà cung cấp</DialogTitle>
        </DialogHeader>
        <form onSubmit={handleSubmit} className="flex max-h-[70vh] flex-col gap-4 overflow-y-auto">
          <div className="flex flex-col gap-2">
            <Label>Nhà cung cấp</Label>
            <Select value={supplierId} onValueChange={setSupplierId}>
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn nhà cung cấp" />
              </SelectTrigger>
              <SelectContent>
                {suppliers.map((s) => (
                  <SelectItem key={s.id} value={String(s.id)}>
                    {s.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.supplier_id && <p className="text-sm text-destructive">{errors.supplier_id[0]}</p>}
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="sp-amount">Số tiền</Label>
              <Input
                id="sp-amount"
                type="number"
                step="any"
                value={amount}
                onChange={(e) => setAmount(e.target.value)}
              />
              {errors.amount && <p className="text-sm text-destructive">{errors.amount[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="sp-date">Ngày thanh toán</Label>
              <Input
                id="sp-date"
                type="date"
                value={paymentDate}
                onChange={(e) => setPaymentDate(e.target.value)}
              />
              {errors.payment_date && <p className="text-sm text-destructive">{errors.payment_date[0]}</p>}
            </div>
          </div>

          <div className="flex flex-col gap-2">
            <Label>Hình thức</Label>
            <Select value={method} onValueChange={setMethod}>
              <SelectTrigger className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="cash">Tiền mặt</SelectItem>
                <SelectItem value="bank_transfer">Chuyển khoản</SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div className="flex flex-col gap-2">
            <Label htmlFor="sp-notes">Ghi chú</Label>
            <Input id="sp-notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
          </div>

          {(receivings.length > 0 || purchaseOrders.length > 0) && (
            <p className="text-xs text-muted-foreground">
              Phần chưa phân bổ ({formatMoney(unallocated)}) sẽ tự động dùng cho phiếu nhận hàng nợ cũ nhất.
            </p>
          )}

          {receivings.length > 0 && (
            <div className="flex flex-col gap-2">
              <Label>Thanh toán theo phiếu nhận hàng (tùy chọn)</Label>
              <div className="border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Phiếu nhận hàng</TableHead>
                      <TableHead className="text-right">Còn nợ</TableHead>
                      <TableHead className="w-32 text-right">Phân bổ</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {receivings.map((r) => (
                      <TableRow key={r.id}>
                        <TableCell className="font-mono text-xs">{r.code}</TableCell>
                        <TableCell className="text-right">{formatMoney(r.remaining_amount)}</TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="any"
                            className="text-right"
                            placeholder="0"
                            value={receivingAllocations[r.id] ?? ''}
                            onChange={(e) =>
                              setReceivingAllocations((current) => ({ ...current, [r.id]: e.target.value }))
                            }
                          />
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </div>
          )}

          {purchaseOrders.length > 0 && (
            <div className="flex flex-col gap-2">
              <Label>Đặt cọc theo đơn đặt hàng (tùy chọn, chưa nhận hàng)</Label>
              <div className="border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Đơn đặt hàng</TableHead>
                      <TableHead className="text-right">Ước tính còn lại</TableHead>
                      <TableHead className="w-32 text-right">Đặt cọc</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {purchaseOrders.map((po) => (
                      <TableRow key={po.id}>
                        <TableCell className="font-mono text-xs">{po.code}</TableCell>
                        <TableCell className="text-right">{formatMoney(po.remaining_estimate)}</TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="any"
                            className="text-right"
                            placeholder="0"
                            value={poAllocations[po.id] ?? ''}
                            onChange={(e) => setPoAllocations((current) => ({ ...current, [po.id]: e.target.value }))}
                          />
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            </div>
          )}
          {errors.allocations && <p className="text-sm text-destructive">{errors.allocations[0]}</p>}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Hủy
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? 'Đang lưu...' : 'Lưu'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

export function SupplierPaymentsPage() {
  const [payments, setPayments] = useState<SupplierPayment[]>([])
  const [suppliers, setSuppliers] = useState<Supplier[]>([])
  const [summary, setSummary] = useState<SupplierPayableSummary | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [supplierFilter, setSupplierFilter] = useState('all')
  const [dialogOpen, setDialogOpen] = useState(false)

  useEffect(() => {
    api
      .get<Supplier[]>('/api/suppliers', { params: { status: 'active' } })
      .then(({ data }) => setSuppliers(data))
      .catch(() => toast.error('Không thể tải danh sách nhà cung cấp.'))
  }, [])

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  async function loadPayments() {
    setIsLoading(true)
    try {
      const { data } = await api.get<SupplierPayment[]>('/api/supplier-payments', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(supplierFilter !== 'all' ? { supplier_id: supplierFilter } : {}),
        },
      })
      setPayments(data)
    } catch {
      toast.error('Không thể tải danh sách thanh toán.')
    } finally {
      setIsLoading(false)
    }
  }

  async function loadSummary() {
    if (supplierFilter === 'all') {
      setSummary(null)
      return
    }
    try {
      const { data } = await api.get<SupplierPayableSummary>('/api/supplier-payments/summary', {
        params: { supplier_id: supplierFilter },
      })
      setSummary(data)
    } catch {
      setSummary(null)
    }
  }

  useEffect(() => {
    loadPayments()
    loadSummary()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, supplierFilter])

  const hasFilter = debouncedSearch || supplierFilter !== 'all'

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Thanh toán cho nhà cung cấp</h1>
        <Button size="sm" onClick={() => setDialogOpen(true)}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã thanh toán..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <Select value={supplierFilter} onValueChange={setSupplierFilter}>
          <SelectTrigger className="w-56">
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
      </div>

      {summary && (
        <div className="grid grid-cols-3 gap-4 border p-4 text-sm">
          <div>
            <p className="text-muted-foreground">Tổng công nợ phải trả</p>
            <p className="text-base font-semibold">{formatMoney(summary.total_payable)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Đã thanh toán</p>
            <p className="text-base font-semibold">{formatMoney(summary.total_paid)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Còn phải trả</p>
            <p className="text-base font-semibold">{formatMoney(summary.remaining_payable)}</p>
          </div>
        </div>
      )}

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã thanh toán</TableHead>
              <TableHead>Nhà cung cấp</TableHead>
              <TableHead className="text-right">Số tiền</TableHead>
              <TableHead>Ngày thanh toán</TableHead>
              <TableHead>Hình thức</TableHead>
              <TableHead>Phân bổ</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && payments.length === 0 && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  {hasFilter ? 'Không tìm thấy thanh toán phù hợp.' : 'Chưa có thanh toán nào.'}
                </TableCell>
              </TableRow>
            )}
            {payments.map((p) => (
              <TableRow key={p.id}>
                <TableCell className="font-mono text-xs">{p.code}</TableCell>
                <TableCell>{p.supplier?.name ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(p.amount)}</TableCell>
                <TableCell>{p.payment_date}</TableCell>
                <TableCell>{p.method ? (methodLabels[p.method] ?? p.method) : '—'}</TableCell>
                <TableCell className="text-xs">
                  {(p.allocations ?? []).length > 0 ? (
                    <div className="flex flex-col gap-0.5">
                      {p.allocations!.map((a) => (
                        <span key={a.id}>
                          {a.purchase_order_id
                            ? `Đặt cọc ${a.purchase_order?.code ?? `#${a.purchase_order_id}`}`
                            : (a.purchase_receiving?.code ?? `#${a.purchase_receiving_id}`)}
                          : {formatMoney(a.amount)}
                        </span>
                      ))}
                    </div>
                  ) : (
                    <span className="text-muted-foreground">Chưa phân bổ</span>
                  )}
                  {Number(p.unallocated_amount) > 0 && (
                    <p className="text-muted-foreground">
                      Chưa phân bổ: {formatMoney(p.unallocated_amount)}
                    </p>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <CreatePaymentDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        suppliers={suppliers}
        defaultSupplierId={supplierFilter}
        onSaved={async () => {
          await loadPayments()
          await loadSummary()
        }}
      />
    </div>
  )
}
