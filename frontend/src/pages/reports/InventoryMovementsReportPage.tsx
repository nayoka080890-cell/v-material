import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import api from '@/lib/api'
import type { InventoryMovementEntry, InventoryMovementType, Product, Warehouse } from '@/lib/master-data-types'
import { inventoryMovementTypeLabels } from '@/lib/inventory-movement-type'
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

import { formatMoney } from '@/utils/format'

export function InventoryMovementsReportPage() {
  const [movements, setMovements] = useState<InventoryMovementEntry[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [productFilter, setProductFilter] = useState('all')
  const [warehouseFilter, setWarehouseFilter] = useState('all')
  const [typeFilter, setTypeFilter] = useState<InventoryMovementType | 'all'>('all')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [isLoading, setIsLoading] = useState(true)

  useEffect(() => {
    api.get<Product[]>('/api/products').then(({ data }) => setProducts(data)).catch(() => undefined)
    api
      .get<Warehouse[]>('/api/warehouses', { params: { status: 'active' } })
      .then(({ data }) => setWarehouses(data))
      .catch(() => undefined)
  }, [])

  async function loadMovements() {
    setIsLoading(true)
    try {
      const { data } = await api.get<InventoryMovementEntry[]>('/api/reports/inventory-movements', {
        params: {
          ...(productFilter !== 'all' ? { product_id: productFilter } : {}),
          ...(warehouseFilter !== 'all' ? { warehouse_id: warehouseFilter } : {}),
          ...(typeFilter !== 'all' ? { type: typeFilter } : {}),
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      })
      setMovements(data)
    } catch {
      toast.error('Không thể tải lịch sử nhập/xuất/chuyển/điều chỉnh.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadMovements()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [productFilter, warehouseFilter, typeFilter, dateFrom, dateTo])

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Nhập / Xuất / Chuyển / Điều chỉnh tồn kho</h1>

      <div className="flex flex-wrap items-end gap-3">
        <div className="flex flex-col gap-2">
          <Label>Sản phẩm</Label>
          <Select value={productFilter} onValueChange={setProductFilter}>
            <SelectTrigger className="w-56">
              <SelectValue placeholder="Sản phẩm" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Tất cả sản phẩm</SelectItem>
              {products.map((p) => (
                <SelectItem key={p.id} value={String(p.id)}>
                  {p.sku} — {p.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex flex-col gap-2">
          <Label>Kho</Label>
          <Select value={warehouseFilter} onValueChange={setWarehouseFilter}>
            <SelectTrigger className="w-48">
              <SelectValue placeholder="Kho" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Tất cả kho</SelectItem>
              {warehouses.map((w) => (
                <SelectItem key={w.id} value={String(w.id)}>
                  {w.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex flex-col gap-2">
          <Label>Loại giao dịch</Label>
          <Select
            value={typeFilter}
            onValueChange={(value) => setTypeFilter(value as InventoryMovementType | 'all')}
          >
            <SelectTrigger className="w-56">
              <SelectValue placeholder="Loại giao dịch" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Tất cả loại</SelectItem>
              {Object.entries(inventoryMovementTypeLabels).map(([value, label]) => (
                <SelectItem key={value} value={value}>
                  {label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex flex-col gap-2">
          <Label htmlFor="mov-from">Từ ngày</Label>
          <Input id="mov-from" type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
        </div>
        <div className="flex flex-col gap-2">
          <Label htmlFor="mov-to">Đến ngày</Label>
          <Input id="mov-to" type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
        </div>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Thời gian</TableHead>
              <TableHead>Sản phẩm</TableHead>
              <TableHead>Kho</TableHead>
              <TableHead>Loại giao dịch</TableHead>
              <TableHead className="text-right">Số lượng</TableHead>
              <TableHead>Ghi chú</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && movements.length === 0 && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  Không có giao dịch nào phù hợp.
                </TableCell>
              </TableRow>
            )}
            {movements.map((m) => (
              <TableRow key={m.id}>
                <TableCell className="text-xs">{m.created_at}</TableCell>
                <TableCell>
                  {m.product?.sku} — {m.product?.name}
                </TableCell>
                <TableCell>{m.warehouse?.name ?? '—'}</TableCell>
                <TableCell>{inventoryMovementTypeLabels[m.type] ?? m.type}</TableCell>
                <TableCell className={`text-right ${Number(m.quantity) < 0 ? 'text-destructive' : 'text-success'}`}>
                  {formatMoney(m.quantity)}
                </TableCell>
                <TableCell className="text-muted-foreground">{m.note ?? '—'}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
