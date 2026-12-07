import { useEffect, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import type {
  Customer,
  CustomerPayment,
  CustomerReceivableSummary,
  CustomerSalesOrderDebt,
} from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { formatMoney } from '@/utils/format'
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

// const methodLabels: Record<string, string> = {
//   cash: 'Tiền mặt',
//   bank_transfer: 'Chuyển khoản',
// }

interface CreatePaymentDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  customers: Customer[]
  defaultCustomerId: string
  onSaved: () => Promise<void>
}

function CreatePaymentDialog({ open, onOpenChange, customers, defaultCustomerId, onSaved }: CreatePaymentDialogProps) {
  const [customerId, setCustomerId] = useState('')
  const [amount, setAmount] = useState('')
  const [paymentDate, setPaymentDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [method, setMethod] = useState('cash')
  const [notes, setNotes] = useState('')
  const [debtOrders, setDebtOrders] = useState<CustomerSalesOrderDebt[]>([])
  // Task 20: nhân viên có thể chọn tay phân bổ cho từng order; để trống thì phần đó tự động
  // chảy vào nợ cũ nhất (BR-017), xử lý hoàn toàn ở backend.
  const [allocations, setAllocations] = useState<Record<number, string>>({})
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (!open) {
      setAmount('')
      setPaymentDate(new Date().toISOString().slice(0, 10))
      setMethod('cash')
      setNotes('')
      setDebtOrders([])
      setAllocations({})
      setErrors({})
      return
    }
    setCustomerId(defaultCustomerId && defaultCustomerId !== 'all' ? defaultCustomerId : '')
  }, [open, defaultCustomerId])

  useEffect(() => {
    if (!open || !customerId) {
      setDebtOrders([])
      setAllocations({})
      return
    }
    api
      .get<CustomerSalesOrderDebt[]>('/api/customer-payments/sales-orders', { params: { customer_id: customerId } })
      .then(({ data }) => {
        setDebtOrders(data.filter((o) => Number(o.remaining_amount) > 0))
        setAllocations({})
      })
      .catch(() => toast.error('Không thể tải công nợ theo đơn bán hàng.'))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, customerId])

  function updateAllocation(soId: number, value: string) {
    setAllocations((current) => ({ ...current, [soId]: value }))
  }

  const allocatedTotal = Object.values(allocations).reduce((sum, v) => sum + (Number(v) || 0), 0)
  const unallocated = Math.max(0, (Number(amount) || 0) - allocatedTotal)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const manualAllocations = Object.entries(allocations)
      .filter(([, value]) => Number(value) > 0)
      .map(([soId, value]) => ({ sales_order_id: Number(soId), amount: value }))

    try {
      await api.post('/api/customer-payments', {
        customer_id: Number(customerId),
        amount,
        payment_date: paymentDate,
        method: method || null,
        notes: notes || null,
        ...(manualAllocations.length > 0 ? { allocations: manualAllocations } : {}),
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
          <DialogTitle>Ghi nhận thanh toán của khách hàng</DialogTitle>
        </DialogHeader>
        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          <div className="flex flex-col gap-2">
            <Label>Khách hàng</Label>
            <Select value={customerId} onValueChange={setCustomerId}>
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn khách hàng" />
              </SelectTrigger>
              <SelectContent>
                {customers.map((c) => (
                  <SelectItem key={c.id} value={String(c.id)}>
                    {c.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.customer_id && <p className="text-sm text-destructive">{errors.customer_id[0]}</p>}
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="cp-amount">Số tiền</Label>
              <Input
                id="cp-amount"
                type="number"
                step="any"
                value={amount}
                onChange={(e) => setAmount(e.target.value)}
              />
              {errors.amount && <p className="text-sm text-destructive">{errors.amount[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="cp-date">Ngày thanh toán</Label>
              <Input
                id="cp-date"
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
            <Label htmlFor="cp-notes">Ghi chú</Label>
            <Input id="cp-notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
          </div>

          {debtOrders.length > 0 && (
            <div className="flex flex-col gap-2">
              <Label>Phân bổ cho đơn bán hàng (tùy chọn)</Label>
              <p className="text-xs text-muted-foreground">
                Phần chưa phân bổ ({formatMoney(unallocated)}) sẽ tự động dùng cho công nợ cũ nhất.
              </p>
              <div className="border">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Đơn bán hàng</TableHead>
                      <TableHead className="text-right">Còn nợ</TableHead>
                      <TableHead className="w-32 text-right">Phân bổ</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {debtOrders.map((so) => (
                      <TableRow key={so.id}>
                        <TableCell className="font-mono text-xs">{so.code}</TableCell>
                        <TableCell className="text-right">{formatMoney(so.remaining_amount)}</TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="any"
                            className="text-right"
                            placeholder="0"
                            value={allocations[so.id] ?? ''}
                            onChange={(e) => updateAllocation(so.id, e.target.value)}
                          />
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
              {errors.allocations && <p className="text-sm text-destructive">{errors.allocations[0]}</p>}
            </div>
          )}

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

export function CustomerPaymentsPage() {
  const [payments, setPayments] = useState<CustomerPayment[]>([])
  const [customers, setCustomers] = useState<Customer[]>([])
  const [summary, setSummary] = useState<CustomerReceivableSummary | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [customerFilter, setCustomerFilter] = useState('all')
  const [dialogOpen, setDialogOpen] = useState(false)

  useEffect(() => {
    api
      .get<Customer[]>('/api/customers', { params: { status: 'active' } })
      .then(({ data }) => setCustomers(data))
      .catch(() => toast.error('Không thể tải danh sách khách hàng.'))
  }, [])

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  async function loadPayments() {
    setIsLoading(true)
    try {
      const { data } = await api.get<CustomerPayment[]>('/api/customer-payments', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(customerFilter !== 'all' ? { customer_id: customerFilter } : {}),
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
    if (customerFilter === 'all') {
      setSummary(null)
      return
    }
    try {
      const { data } = await api.get<CustomerReceivableSummary>('/api/customer-payments/summary', {
        params: { customer_id: customerFilter },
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
  }, [debouncedSearch, customerFilter])

  const hasFilter = debouncedSearch || customerFilter !== 'all'

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Thanh toán của khách hàng</h1>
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
        <Select value={customerFilter} onValueChange={setCustomerFilter}>
          <SelectTrigger className="w-56">
            <SelectValue placeholder="Khách hàng" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả khách hàng</SelectItem>
            {customers.map((c) => (
              <SelectItem key={c.id} value={String(c.id)}>
                {c.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      {summary && (
        <div className="grid grid-cols-4 gap-4 border p-4 text-sm">
          <div>
            <p className="text-muted-foreground">Tổng công nợ phải thu</p>
            <p className="text-base font-semibold">{formatMoney(summary.total_receivable)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Đã thanh toán</p>
            <p className="text-base font-semibold">{formatMoney(summary.total_paid)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Hàng trả lại</p>
            <p className="text-base font-semibold">{formatMoney(summary.total_returns)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Còn phải thu</p>
            <p className="text-base font-semibold">{formatMoney(summary.remaining_receivable)}</p>
          </div>
        </div>
      )}

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã thanh toán</TableHead>
              <TableHead>Khách hàng</TableHead>
              <TableHead className="text-right">Số tiền</TableHead>
              <TableHead className="text-right">Ngày</TableHead>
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
                <TableCell>{p.customer?.name ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(p.amount)}</TableCell>
                <TableCell className="text-right">{p.payment_date}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <CreatePaymentDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        customers={customers}
        defaultCustomerId={customerFilter}
        onSaved={async () => {
          await loadPayments()
          await loadSummary()
        }}
      />
    </div>
  )
}
