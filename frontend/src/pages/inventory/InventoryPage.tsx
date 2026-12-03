import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Search } from 'lucide-react'
import api from '@/lib/api'
import type { InventorySourceCoil, InventoryStockRow, ProductType, Warehouse } from '@/lib/master-data-types'
import { productTypeLabels } from '@/lib/product-type'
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

export function InventoryPage() {
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [warehouseFilter, setWarehouseFilter] = useState('all')
  const [productTypeFilter, setProductTypeFilter] = useState<ProductType | 'all'>('all')
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [stocks, setStocks] = useState<InventoryStockRow[]>([])
  const [coils, setCoils] = useState<InventorySourceCoil[]>([])
  const [isLoading, setIsLoading] = useState(true)

  const isTonView = productTypeFilter === 'ton'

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
        if (isTonView) {
          const { data } = await api.get<InventorySourceCoil[]>('/api/inventory/sources', {
            params: {
              ...(warehouseFilter !== 'all' ? { warehouse_id: warehouseFilter } : {}),
              ...(debouncedSearch ? { search: debouncedSearch } : {}),
            },
          })
          setCoils(data)
        } else {
          const { data } = await api.get<InventoryStockRow[]>('/api/inventory/stocks', {
            params: {
              ...(warehouseFilter !== 'all' ? { warehouse_id: warehouseFilter } : {}),
              ...(productTypeFilter !== 'all' ? { product_type: productTypeFilter } : {}),
              ...(debouncedSearch ? { search: debouncedSearch } : {}),
            },
          })
          setStocks(data)
        }
      } catch {
        toast.error('Không thể tải dữ liệu tồn kho.')
      } finally {
        setIsLoading(false)
      }
    }
    load()
  }, [warehouseFilter, productTypeFilter, debouncedSearch, isTonView])

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Kiểm tra tồn kho</h1>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder={isTonView ? 'Tìm theo mã cuộn...' : 'Tìm theo tên hoặc SKU...'}
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <Select value={warehouseFilter} onValueChange={setWarehouseFilter}>
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Kho hàng" />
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
        <Select
          value={productTypeFilter}
          onValueChange={(value) => setProductTypeFilter(value as ProductType | 'all')}
        >
          <SelectTrigger className="w-48">
            <SelectValue placeholder="Nhóm hàng" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả nhóm hàng</SelectItem>
            {Object.entries(productTypeLabels).map(([value, label]) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      {isTonView ? (
        <div className="border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Mã cuộn</TableHead>
                <TableHead>Sản phẩm</TableHead>
                <TableHead>Kho</TableHead>
                <TableHead className="text-right">Dài ban đầu (m)</TableHead>
                <TableHead className="text-right">Còn lại (m)</TableHead>
                <TableHead className="text-right">Trọng lượng ban đầu (kg)</TableHead>
                <TableHead className="text-right">Giá nhập / kg</TableHead>
                <TableHead className="text-right">Giá bán hiện tại / kg</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!isLoading && coils.length === 0 && (
                <TableRow>
                  <TableCell colSpan={8} className="text-center text-muted-foreground">
                    Không có cuộn tôn nào còn tồn.
                  </TableCell>
                </TableRow>
              )}
              {coils.map((coil) => (
                <TableRow key={coil.id}>
                  <TableCell className="font-mono text-xs">{coil.code}</TableCell>
                  <TableCell>
                    {coil.product?.sku} — {coil.product?.name}
                  </TableCell>
                  <TableCell>{coil.warehouse?.name ?? '—'}</TableCell>
                  <TableCell className="text-right">{formatMoney(coil.original_length)}</TableCell>
                  <TableCell className="text-right">{formatMoney(coil.remaining_length)}</TableCell>
                  <TableCell className="text-right">{formatMoney(coil.original_weight)}</TableCell>
                  <TableCell className="text-right">{formatMoney(coil.purchase_price_per_kg)}</TableCell>
                  <TableCell className="text-right">{formatMoney(coil.product?.selling_price ?? '0')}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      ) : (
        <div className="border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Kho</TableHead>
                <TableHead>Nhóm hàng</TableHead>
                <TableHead>SKU</TableHead>
                <TableHead>Tên</TableHead>
                <TableHead className="text-right">Tồn kho</TableHead>
                <TableHead className="text-right">Giá nhập</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!isLoading && stocks.length === 0 && (
                <TableRow>
                  <TableCell colSpan={7} className="text-center text-muted-foreground">
                    Không có dữ liệu tồn kho.
                  </TableCell>
                </TableRow>
              )}
              {stocks.map((stock) => (
                <TableRow key={stock.id}>
                  <TableCell>{stock.warehouse?.name ?? '—'}</TableCell>
                  <TableCell>
                    {stock.product ? productTypeLabels[stock.product.product_type] : '—'}
                  </TableCell>
                  <TableCell className="font-mono text-xs">{stock.product?.sku}</TableCell>
                  <TableCell>{stock.product?.name}</TableCell>
                  <TableCell className="text-right">
                    {formatMoney(stock.quantity)}  {stock.product ? stock.product.sale_unit ? stock.product.sale_unit.symbol : '' : ''} 
                  </TableCell>
                  <TableCell className="text-right">{formatMoney(stock.reference_cost)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  )
}
