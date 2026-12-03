import { useEffect, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { Customer, InventorySourceCoil, Product, Unit, Warehouse } from '@/lib/master-data-types'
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

interface ItemFormState {
  product_id: string
  unit_id: string
  quantity: string
  unit_price: string
  original_inventory_source_id: string
}

const emptyItem: ItemFormState = {
  product_id: '',
  unit_id: '',
  quantity: '',
  unit_price: '',
  original_inventory_source_id: '',
}

export function CustomerReturnFormPage() {
  const navigate = useNavigate()

  const [customers, setCustomers] = useState<Customer[]>([])
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [units, setUnits] = useState<Unit[]>([])
  const [sourceOptions, setSourceOptions] = useState<Record<number, InventorySourceCoil[]>>({})

  const [customerId, setCustomerId] = useState('')
  const [warehouseId, setWarehouseId] = useState('')
  const [returnDate, setReturnDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [notes, setNotes] = useState('')
  const [items, setItems] = useState<ItemFormState[]>([{ ...emptyItem }])
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    api
      .get<Customer[]>('/api/customers', { params: { status: 'active' } })
      .then(({ data }) => setCustomers(data))
      .catch(() => toast.error('Không thể tải danh sách khách hàng.'))
    api
      .get<Warehouse[]>('/api/warehouses', { params: { status: 'active' } })
      .then(({ data }) => setWarehouses(data))
      .catch(() => toast.error('Không thể tải danh sách kho.'))
    api
      .get<Product[]>('/api/products', { params: { status: 'active' } })
      .then(({ data }) => setProducts(data))
      .catch(() => toast.error('Không thể tải danh sách sản phẩm.'))
    api
      .get<Unit[]>('/api/units')
      .then(({ data }) => setUnits(data))
      .catch(() => toast.error('Không thể tải danh sách đơn vị.'))
  }, [])

  function isTonProduct(productId: string): boolean {
    return products.find((p) => String(p.id) === productId)?.product_type === 'ton'
  }

  function updateItem(index: number, patch: Partial<ItemFormState>) {
    setItems((current) => current.map((item, i) => (i === index ? { ...item, ...patch } : item)))
  }

  async function handleProductChange(index: number, productId: string) {
    const product = products.find((p) => String(p.id) === productId)
    updateItem(index, {
      product_id: productId,
      unit_id: product ? String(product.sale_unit_id ?? product.unit_id) : '',
      original_inventory_source_id: '',
    })

    if (product?.product_type === 'ton') {
      try {
        const { data } = await api.get<InventorySourceCoil[]>('/api/inventory/sources', {
          params: { product_id: productId },
        })
        setSourceOptions((current) => ({ ...current, [index]: data }))
      } catch {
        toast.error('Không thể tải danh sách cuộn tham khảo.')
      }
    }
  }

  function addItem() {
    setItems((current) => [...current, { ...emptyItem }])
  }

  function removeItem(index: number) {
    if (items.length === 1) return
    setItems((current) => current.filter((_, i) => i !== index))
  }

  function itemError(index: number, field: keyof ItemFormState): string | undefined {
    return errors[`items.${index}.${field}`]?.[0]
  }

  function lineTotal(item: ItemFormState): number {
    return (Number(item.quantity) || 0) * (Number(item.unit_price) || 0)
  }

  const total = items.reduce((sum, item) => sum + lineTotal(item), 0)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      customer_id: Number(customerId),
      warehouse_id: Number(warehouseId),
      return_date: returnDate,
      notes: notes || null,
      items: items.map((item) => ({
        product_id: Number(item.product_id),
        unit_id: Number(item.unit_id),
        quantity: item.quantity,
        unit_price: item.unit_price,
        ...(isTonProduct(item.product_id) && item.original_inventory_source_id
          ? { original_inventory_source_id: Number(item.original_inventory_source_id) }
          : {}),
      })),
    }

    try {
      const { data } = await api.post('/api/customer-returns', payload)
      toast.success('Đã ghi nhận trả hàng.')
      navigate(`/customer-returns/${data.id}`)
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
      <h1 className="text-page-title font-semibold">Thêm trả hàng</h1>

      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        <div className="grid grid-cols-3 gap-4">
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
          <div className="flex flex-col gap-2">
            <Label>Kho nhận hàng trả</Label>
            <Select value={warehouseId} onValueChange={setWarehouseId}>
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
            <Label htmlFor="cr-date">Ngày trả</Label>
            <Input id="cr-date" type="date" value={returnDate} onChange={(e) => setReturnDate(e.target.value)} />
          </div>
        </div>

        <div className="flex flex-col gap-2">
          <Label htmlFor="cr-notes">Ghi chú</Label>
          <Input id="cr-notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
        </div>

        <div className="flex flex-col gap-2">
          <div className="flex items-center justify-between">
            <Label>Danh sách sản phẩm trả lại</Label>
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
                  <TableHead className="w-32">Đơn vị</TableHead>
                  <TableHead className="w-28 text-right">Số lượng</TableHead>
                  <TableHead className="w-36 text-right">Đơn giá</TableHead>
                  <TableHead className="w-48">Nguồn gốc (tùy chọn)</TableHead>
                  <TableHead className="w-28 text-right">Thành tiền</TableHead>
                  <TableHead className="w-16" />
                </TableRow>
              </TableHeader>
              <TableBody>
                {items.map((item, index) => (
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
                      <Select
                        value={item.unit_id}
                        onValueChange={(value) => updateItem(index, { unit_id: value })}
                      >
                        <SelectTrigger className="w-full">
                          <SelectValue placeholder="Đơn vị" />
                        </SelectTrigger>
                        <SelectContent>
                          {units.map((u) => (
                            <SelectItem key={u.id} value={String(u.id)}>
                              {u.symbol}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </TableCell>
                    <TableCell>
                      <Input
                        type="number"
                        step="any"
                        className="text-right"
                        value={item.quantity}
                        onChange={(e) => updateItem(index, { quantity: e.target.value })}
                      />
                      {itemError(index, 'quantity') && (
                        <p className="text-sm text-destructive">{itemError(index, 'quantity')}</p>
                      )}
                    </TableCell>
                    <TableCell>
                      <Input
                        type="number"
                        step="any"
                        className="text-right"
                        value={item.unit_price}
                        onChange={(e) => updateItem(index, { unit_price: e.target.value })}
                      />
                      {itemError(index, 'unit_price') && (
                        <p className="text-sm text-destructive">{itemError(index, 'unit_price')}</p>
                      )}
                    </TableCell>
                    <TableCell>
                      {isTonProduct(item.product_id) ? (
                        <Select
                          value={item.original_inventory_source_id}
                          onValueChange={(value) => updateItem(index, { original_inventory_source_id: value })}
                        >
                          <SelectTrigger className="w-full">
                            <SelectValue placeholder="Không rõ nguồn gốc" />
                          </SelectTrigger>
                          <SelectContent>
                            {(sourceOptions[index] ?? []).map((s) => (
                              <SelectItem key={s.id} value={String(s.id)}>
                                {s.code} — còn {formatMoney(Number(s.remaining_length))}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      ) : (
                        <span className="text-sm text-muted-foreground">—</span>
                      )}
                    </TableCell>
                    <TableCell className="text-right">{formatMoney(lineTotal(item))}</TableCell>
                    <TableCell className="text-right">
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
                ))}
              </TableBody>
            </Table>
          </div>
          <p className="text-right text-sm font-semibold">Tổng giá trị trả hàng: {formatMoney(total)}</p>
        </div>

        <div className="flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={() => navigate('/customer-returns')}>
            Hủy
          </Button>
          <Button type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Đang lưu...' : 'Lưu'}
          </Button>
        </div>
      </form>
    </div>
  )
}
