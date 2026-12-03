import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Eye, Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import type { Customer, CustomerReturn } from '@/lib/master-data-types'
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

export function CustomerReturnsPage() {
  const navigate = useNavigate()
  const [returns, setReturns] = useState<CustomerReturn[]>([])
  const [customers, setCustomers] = useState<Customer[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [customerFilter, setCustomerFilter] = useState('all')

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

  async function loadReturns() {
    setIsLoading(true)
    try {
      const { data } = await api.get<CustomerReturn[]>('/api/customer-returns', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(customerFilter !== 'all' ? { customer_id: customerFilter } : {}),
        },
      })
      setReturns(data)
    } catch {
      toast.error('Không thể tải danh sách trả hàng.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadReturns()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, customerFilter])

  const hasFilter = debouncedSearch || customerFilter !== 'all'

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Trả hàng của khách hàng</h1>
        <Button size="sm" onClick={() => navigate('/customer-returns/create')}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã trả hàng..."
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

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã trả hàng</TableHead>
              <TableHead>Khách hàng</TableHead>
              <TableHead>Kho nhận</TableHead>
              <TableHead>Ngày trả</TableHead>
              <TableHead className="text-right">Số dòng hàng</TableHead>
              <TableHead className="text-right">Giá trị</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && returns.length === 0 && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  {hasFilter ? 'Không tìm thấy trả hàng phù hợp.' : 'Chưa có trả hàng nào.'}
                </TableCell>
              </TableRow>
            )}
            {returns.map((r) => (
              <TableRow key={r.id}>
                <TableCell className="font-mono text-xs">{r.code}</TableCell>
                <TableCell>{r.customer?.name ?? '—'}</TableCell>
                <TableCell>{r.warehouse?.name ?? '—'}</TableCell>
                <TableCell>{r.return_date}</TableCell>
                <TableCell className="text-right">{r.items_count ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(r.total_amount)}</TableCell>
                <TableCell className="text-right">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    title="Xem chi tiết"
                    onClick={() => navigate(`/customer-returns/${r.id}`)}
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
