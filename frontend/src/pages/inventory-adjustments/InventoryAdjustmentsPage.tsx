import { useEffect, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import type {
  InventoryAdjustment,
  InventorySourceCoil,
  InventoryStockRow,
  Product,
  Warehouse,
} from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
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

export function InventoryAdjustmentsPage() {
  const [adjustments, setAdjustments] = useState<InventoryAdjustment[]>([])
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [warehouseFilter, setWarehouseFilter] = useState('all')
  const [dialogOpen, setDialogOpen] = useState(false)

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

  async function loadAdjustments() {
    setIsLoading(true)
    try {
      const { data } = await api.get<InventoryAdjustment[]>('/api/inventory-adjustments', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(warehouseFilter !== 'all' ? { warehouse_id: warehouseFilter } : {}),
        },
      })
      setAdjustments(data)
    } catch {
      toast.error('Không thể tải lịch sử điều chỉnh tồn kho.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadAdjustments()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, warehouseFilter])

  const hasFilter = debouncedSearch || warehouseFilter !== 'all'

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Điều chỉnh tồn kho</h1>
        <Button size="sm" onClick={() => setDialogOpen(true)}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã điều chỉnh..."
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
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã</TableHead>
              <TableHead>Sản phẩm</TableHead>
              <TableHead>Kho</TableHead>
              <TableHead>Cuộn</TableHead>
              <TableHead className="text-right">Trước</TableHead>
              <TableHead className="text-right">Thay đổi</TableHead>
              <TableHead className="text-right">Sau</TableHead>
              <TableHead>Lý do</TableHead>
              <TableHead>Người thực hiện</TableHead>
              <TableHead>Thời gian</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && adjustments.length === 0 && (
              <TableRow>
                <TableCell colSpan={10} className="text-center text-muted-foreground">
                  {hasFilter ? 'Không tìm thấy điều chỉnh phù hợp.' : 'Chưa có điều chỉnh tồn kho nào.'}
                </TableCell>
              </TableRow>
            )}
            {adjustments.map((a) => (
              <TableRow key={a.id}>
                <TableCell className="font-mono text-xs">{a.code}</TableCell>
                <TableCell>
                  {a.product?.sku} — {a.product?.name}
                </TableCell>
                <TableCell>{a.warehouse?.name ?? '—'}</TableCell>
                <TableCell className="font-mono text-xs">{a.inventory_source?.code ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(a.quantity_before)}</TableCell>
                <TableCell
                  className={`text-right ${Number(a.quantity_change) < 0 ? 'text-danger' : 'text-success'}`}
                >
                  {Number(a.quantity_change) > 0 ? '+' : ''}
                  {formatMoney(a.quantity_change)}
                </TableCell>
                <TableCell className="text-right">{formatMoney(a.quantity_after)}</TableCell>
                <TableCell>{a.reason}</TableCell>
                <TableCell>{a.user?.name ?? '—'}</TableCell>
                <TableCell>{a.created_at?.slice(0, 10)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <AdjustmentDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        warehouses={warehouses}
        onSaved={loadAdjustments}
      />
    </div>
  )
}

interface AdjustmentDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  warehouses: Warehouse[]
  onSaved: () => Promise<void> | void
}

function AdjustmentDialog({ open, onOpenChange, warehouses, onSaved }: AdjustmentDialogProps) {
  const [products, setProducts] = useState<Product[]>([])
  const [warehouseId, setWarehouseId] = useState('')
  const [productId, setProductId] = useState('')
  const [sourceId, setSourceId] = useState('')
  const [sources, setSources] = useState<InventorySourceCoil[]>([])
  const [currentQuantity, setCurrentQuantity] = useState<string | null>(null)
  const [quantityChange, setQuantityChange] = useState('')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (!open) return
    api
      .get<Product[]>('/api/products', { params: { status: 'active' } })
      .then(({ data }) => setProducts(data))
      .catch(() => toast.error('Không thể tải danh sách sản phẩm.'))
  }, [open])

  useEffect(() => {
    if (!open) {
      setWarehouseId('')
      setProductId('')
      setSourceId('')
      setSources([])
      setCurrentQuantity(null)
      setQuantityChange('')
      setReason('')
      setErrors({})
    }
  }, [open])

  const product = products.find((p) => String(p.id) === productId)
  const isTon = product?.product_type === 'ton'

  async function handleProductOrWarehouseChange(nextProductId: string, nextWarehouseId: string) {
    setSourceId('')
    setSources([])
    setCurrentQuantity(null)

    const selected = products.find((p) => String(p.id) === nextProductId)
    if (!selected || !nextWarehouseId) return

    if (selected.product_type === 'ton') {
      try {
        const { data } = await api.get<InventorySourceCoil[]>('/api/inventory/sources', {
          params: { product_id: nextProductId, warehouse_id: nextWarehouseId },
        })
        setSources(data)
      } catch {
        toast.error('Không thể tải danh sách cuộn.')
      }
    } else {
      try {
        const { data } = await api.get<InventoryStockRow[]>('/api/inventory/stocks', {
          params: { warehouse_id: nextWarehouseId, search: selected.sku },
        })
        const match = data.find((s) => s.product_id === Number(nextProductId))
        setCurrentQuantity(match ? match.quantity : '0.000')
      } catch {
        toast.error('Không thể tải tồn kho hiện tại.')
      }
    }
  }

  function handleSourceChange(value: string) {
    setSourceId(value)
    const selected = sources.find((s) => String(s.id) === value)
    setCurrentQuantity(selected ? selected.remaining_length : null)
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      product_id: Number(productId),
      warehouse_id: Number(warehouseId),
      inventory_source_id: sourceId ? Number(sourceId) : null,
      quantity_change: quantityChange,
      reason,
    }

    try {
      await api.post('/api/inventory-adjustments', payload)
      toast.success('Đã ghi nhận điều chỉnh tồn kho.')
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

  const after =
    currentQuantity !== null && quantityChange !== ''
      ? (Number(currentQuantity) + Number(quantityChange)).toLocaleString('vi-VN')
      : null

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>Thêm điều chỉnh tồn kho</DialogTitle>
        </DialogHeader>
        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          <div className="flex flex-col gap-2">
            <Label>Kho hàng</Label>
            <Select
              value={warehouseId}
              onValueChange={(value) => {
                setWarehouseId(value)
                handleProductOrWarehouseChange(productId, value)
              }}
            >
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn kho" />
              </SelectTrigger>
              <SelectContent>
                {warehouses.map((w) => (
                  <SelectItem key={w.id} value={String(w.id)}>
                    {w.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.warehouse_id && <p className="text-sm text-destructive">{errors.warehouse_id[0]}</p>}
          </div>

          <div className="flex flex-col gap-2">
            <Label>Sản phẩm</Label>
            <Select
              value={productId}
              onValueChange={(value) => {
                setProductId(value)
                handleProductOrWarehouseChange(value, warehouseId)
              }}
            >
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn sản phẩm" />
              </SelectTrigger>
              <SelectContent>
                {products.map((p) => (
                  <SelectItem key={p.id} value={String(p.id)}>
                    {p.sku} — {p.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.product_id && <p className="text-sm text-destructive">{errors.product_id[0]}</p>}
          </div>

          {isTon && (
            <div className="flex flex-col gap-2">
              <Label>Cuộn</Label>
              <Select value={sourceId} onValueChange={handleSourceChange}>
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Chọn cuộn" />
                </SelectTrigger>
                <SelectContent>
                  {sources.map((s) => (
                    <SelectItem key={s.id} value={String(s.id)}>
                      {s.code} — còn {s.remaining_length}m
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {errors.inventory_source_id && (
                <p className="text-sm text-destructive">{errors.inventory_source_id[0]}</p>
              )}
            </div>
          )}

          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="quantity-change">Thay đổi (+/-)</Label>
              <Input
                id="quantity-change"
                type="number"
                step="any"
                value={quantityChange}
                onChange={(e) => setQuantityChange(e.target.value)}
              />
              {errors.quantity_change && (
                <p className="text-sm text-destructive">{errors.quantity_change[0]}</p>
              )}
            </div>
            <div className="flex flex-col gap-1 justify-end pb-2 text-sm text-muted-foreground">
              {currentQuantity !== null && <p>Hiện tại: {currentQuantity}</p>}
              {after !== null && <p>Sau điều chỉnh: {after}</p>}
            </div>
          </div>

          <div className="flex flex-col gap-2">
            <Label htmlFor="reason">Lý do</Label>
            <Textarea id="reason" required value={reason} onChange={(e) => setReason(e.target.value)} />
            {errors.reason && <p className="text-sm text-destructive">{errors.reason[0]}</p>}
          </div>

          <DialogFooter>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? 'Đang lưu...' : 'Lưu'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
