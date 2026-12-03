import { useEffect, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { InventorySourceCoil, Product, Warehouse } from '@/lib/master-data-types'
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

interface ItemFormState {
  product_id: string
  inventory_source_id: string
  quantity: string
  sources: InventorySourceCoil[]
}

const emptyItem: ItemFormState = { product_id: '', inventory_source_id: '', quantity: '', sources: [] }

export function WarehouseTransferFormPage() {
  const navigate = useNavigate()

  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [fromWarehouseId, setFromWarehouseId] = useState('')
  const [toWarehouseId, setToWarehouseId] = useState('')
  const [transferredDate, setTransferredDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [notes, setNotes] = useState('')
  const [items, setItems] = useState<ItemFormState[]>([{ ...emptyItem }])
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    async function loadMasterData() {
      try {
        const [warehousesRes, productsRes] = await Promise.all([
          api.get<Warehouse[]>('/api/warehouses', { params: { status: 'active' } }),
          api.get<Product[]>('/api/products', { params: { status: 'active' } }),
        ])
        setWarehouses(warehousesRes.data)
        setProducts(productsRes.data)
      } catch {
        toast.error('Không thể tải dữ liệu kho/sản phẩm.')
      }
    }
    loadMasterData()
  }, [])

  function updateItem(index: number, patch: Partial<ItemFormState>) {
    setItems((current) => current.map((item, i) => (i === index ? { ...item, ...patch } : item)))
  }

  async function handleProductChange(index: number, productId: string) {
    const product = products.find((p) => String(p.id) === productId)
    updateItem(index, { product_id: productId, inventory_source_id: '', quantity: '', sources: [] })

    if (product?.product_type === 'ton' && fromWarehouseId) {
      try {
        const { data } = await api.get<InventorySourceCoil[]>('/api/inventory/sources', {
          params: { product_id: productId, warehouse_id: fromWarehouseId },
        })
        updateItem(index, { sources: data })
      } catch {
        toast.error('Không thể tải danh sách cuộn.')
      }
    }
  }

  function handleSourceChange(index: number, sourceId: string) {
    updateItem(index, { inventory_source_id: sourceId, quantity: '' })
  }

  function addItem() {
    setItems((current) => [...current, { ...emptyItem }])
  }

  function removeItem(index: number) {
    setItems((current) => (current.length > 1 ? current.filter((_, i) => i !== index) : current))
  }

  function itemError(index: number, field: 'product_id' | 'inventory_source_id' | 'quantity'): string | undefined {
    return errors[`items.${index}.${field}`]?.[0]
  }

  function productOf(item: ItemFormState): Product | undefined {
    return products.find((p) => String(p.id) === item.product_id)
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      from_warehouse_id: Number(fromWarehouseId),
      to_warehouse_id: Number(toWarehouseId),
      transferred_date: transferredDate,
      notes: notes || null,
      items: items.map((item) => ({
        product_id: Number(item.product_id),
        inventory_source_id: item.inventory_source_id ? Number(item.inventory_source_id) : null,
        quantity: item.quantity,
      })),
    }

    try {
      await api.post('/api/warehouse-transfers', payload)
      toast.success('Đã tạo phiếu chuyển kho.')
      navigate('/warehouse-transfers')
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
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Thêm phiếu chuyển kho</h1>

      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        <div className="grid grid-cols-3 gap-4">
          <div className="flex flex-col gap-2">
            <Label>Kho nguồn</Label>
            <Select
              value={fromWarehouseId}
              onValueChange={(value) => {
                setFromWarehouseId(value)
                setItems([{ ...emptyItem }])
              }}
            >
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn kho nguồn" />
              </SelectTrigger>
              <SelectContent>
                {warehouses.map((w) => (
                  <SelectItem key={w.id} value={String(w.id)}>
                    {w.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.from_warehouse_id && (
              <p className="text-sm text-destructive">{errors.from_warehouse_id[0]}</p>
            )}
          </div>
          <div className="flex flex-col gap-2">
            <Label>Kho đích</Label>
            <Select value={toWarehouseId} onValueChange={setToWarehouseId}>
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn kho đích" />
              </SelectTrigger>
              <SelectContent>
                {warehouses
                  .filter((w) => String(w.id) !== fromWarehouseId)
                  .map((w) => (
                    <SelectItem key={w.id} value={String(w.id)}>
                      {w.name}
                    </SelectItem>
                  ))}
              </SelectContent>
            </Select>
            {errors.to_warehouse_id && (
              <p className="text-sm text-destructive">{errors.to_warehouse_id[0]}</p>
            )}
          </div>
          <div className="flex flex-col gap-2">
            <Label htmlFor="transferred-date">Ngày chuyển</Label>
            <Input
              id="transferred-date"
              type="date"
              value={transferredDate}
              onChange={(e) => setTransferredDate(e.target.value)}
            />
          </div>
        </div>

        {!fromWarehouseId && (
          <p className="text-sm text-muted-foreground">Chọn kho nguồn trước khi thêm sản phẩm cần chuyển.</p>
        )}

        {fromWarehouseId && (
          <div className="flex flex-col gap-2">
            <div className="flex items-center justify-between">
              <Label>Danh sách sản phẩm</Label>
              <Button type="button" variant="outline" size="sm" onClick={addItem}>
                <Plus /> Thêm dòng
              </Button>
            </div>
            {errors.items && <p className="text-sm text-destructive">{errors.items[0]}</p>}

            <div className="border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Sản phẩm</TableHead>
                    <TableHead className="w-56">Cuộn (nếu là Tôn)</TableHead>
                    <TableHead className="w-32 text-right">Số lượng</TableHead>
                    <TableHead className="w-16" />
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {items.map((item, index) => {
                    const product = productOf(item)
                    const isTon = product?.product_type === 'ton'
                    const selectedSource = item.sources.find((s) => String(s.id) === item.inventory_source_id)

                    return (
                      <TableRow key={index}>
                        <TableCell>
                          <Select
                            value={item.product_id}
                            onValueChange={(value) => handleProductChange(index, value)}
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
                          {itemError(index, 'product_id') && (
                            <p className="text-sm text-destructive">{itemError(index, 'product_id')}</p>
                          )}
                        </TableCell>
                        <TableCell>
                          {isTon ? (
                            <>
                              <Select
                                value={item.inventory_source_id}
                                onValueChange={(value) => handleSourceChange(index, value)}
                              >
                                <SelectTrigger className="w-full">
                                  <SelectValue placeholder="Chọn cuộn" />
                                </SelectTrigger>
                                <SelectContent>
                                  {item.sources.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                      {s.code} — còn {s.remaining_length}m
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                              {itemError(index, 'inventory_source_id') && (
                                <p className="text-sm text-destructive">
                                  {itemError(index, 'inventory_source_id')}
                                </p>
                              )}
                            </>
                          ) : (
                            <span className="text-sm text-muted-foreground">—</span>
                          )}
                        </TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="any"
                            className="text-right"
                            value={item.quantity}
                            onChange={(e) => updateItem(index, { quantity: e.target.value })}
                          />
                          {selectedSource && (
                            <p className="text-right text-xs text-muted-foreground">
                              Tối đa {selectedSource.remaining_length}m
                            </p>
                          )}
                          {itemError(index, 'quantity') && (
                            <p className="text-sm text-destructive">{itemError(index, 'quantity')}</p>
                          )}
                        </TableCell>
                        <TableCell>
                          <Button
                            type="button"
                            variant="outline"
                            size="icon-sm"
                            className="text-destructive hover:text-destructive-dark"
                            onClick={() => removeItem(index)}
                            disabled={items.length === 1}
                          >
                            <Trash2 />
                          </Button>
                        </TableCell>
                      </TableRow>
                    )
                  })}
                </TableBody>
              </Table>
            </div>
          </div>
        )}

        <div className="flex flex-col gap-2">
          <Label htmlFor="notes">Ghi chú</Label>
          <Input id="notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
        </div>

        <div className="flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={() => navigate('/warehouse-transfers')}>
            Hủy
          </Button>
          <Button type="submit" disabled={isSubmitting || !fromWarehouseId || !toWarehouseId}>
            {isSubmitting ? 'Đang lưu...' : 'Lưu'}
          </Button>
        </div>
      </form>
    </div>
  )
}
