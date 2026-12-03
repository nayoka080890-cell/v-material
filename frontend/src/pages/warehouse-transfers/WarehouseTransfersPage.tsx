import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Eye, Search } from 'lucide-react'
import api from '@/lib/api'
import type { Warehouse, WarehouseTransfer } from '@/lib/master-data-types'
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

export function WarehouseTransfersPage() {
  const navigate = useNavigate()
  const [transfers, setTransfers] = useState<WarehouseTransfer[]>([])
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [fromWarehouseFilter, setFromWarehouseFilter] = useState('all')
  const [toWarehouseFilter, setToWarehouseFilter] = useState('all')

  useEffect(() => {
    api
      .get<Warehouse[]>('/api/warehouses', { params: { status: 'active' } })
      .then(({ data }) => setWarehouses(data))
      .catch(() => toast.error('Không thể tải danh sách kho.'))
  }, [])

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    async function load() {
      setIsLoading(true)
      try {
        const { data } = await api.get<WarehouseTransfer[]>('/api/warehouse-transfers', {
          params: {
            ...(debouncedSearch ? { search: debouncedSearch } : {}),
            ...(fromWarehouseFilter !== 'all' ? { from_warehouse_id: fromWarehouseFilter } : {}),
            ...(toWarehouseFilter !== 'all' ? { to_warehouse_id: toWarehouseFilter } : {}),
          },
        })
        setTransfers(data)
      } catch {
        toast.error('Không thể tải danh sách phiếu chuyển kho.')
      } finally {
        setIsLoading(false)
      }
    }
    load()
  }, [debouncedSearch, fromWarehouseFilter, toWarehouseFilter])

  const hasFilter = debouncedSearch || fromWarehouseFilter !== 'all' || toWarehouseFilter !== 'all'

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Chuyển kho</h1>
        <Button size="sm" onClick={() => navigate('/warehouse-transfers/create')}>
          Thêm mới
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã phiếu..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <Select value={fromWarehouseFilter} onValueChange={setFromWarehouseFilter}>
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Kho nguồn" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả kho nguồn</SelectItem>
            {warehouses.map((w) => (
              <SelectItem key={w.id} value={String(w.id)}>
                {w.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select value={toWarehouseFilter} onValueChange={setToWarehouseFilter}>
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Kho đích" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả kho đích</SelectItem>
            {warehouses.map((w) => (
              <SelectItem key={w.id} value={String(w.id)}>
                {w.name}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Từ kho</TableHead>
              <TableHead>Đến kho</TableHead>
              <TableHead>Ngày chuyển</TableHead>
              <TableHead className="text-right">Số dòng hàng</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && transfers.length === 0 && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  {hasFilter ? 'Không tìm thấy phiếu chuyển kho phù hợp.' : 'Chưa có phiếu chuyển kho nào.'}
                </TableCell>
              </TableRow>
            )}
            {transfers.map((t) => (
              <TableRow key={t.id}>
                <TableCell className="font-mono text-xs">{t.code}</TableCell>
                <TableCell>{t.from_warehouse?.name ?? '—'}</TableCell>
                <TableCell>{t.to_warehouse?.name ?? '—'}</TableCell>
                <TableCell>{t.transferred_date}</TableCell>
                <TableCell className="text-right">{t.items?.length ?? '—'}</TableCell>
                <TableCell className="text-right">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    title="Xem chi tiết"
                    onClick={() => navigate(`/warehouse-transfers/${t.id}`)}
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
