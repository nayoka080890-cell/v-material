import { useEffect, useState, type FormEvent } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { Product, PurchaseOrder, Supplier, Unit, Warehouse } from '@/lib/master-data-types'
import {
  purchaseOrderStatusClassNames,
  purchaseOrderStatusLabels,
} from '@/lib/purchase-order-status'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { formatMoney } from '@/utils/format'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import ReactSelect from 'react-select';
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
  ordered_price: string
}

const emptyItem: ItemFormState = { product_id: '', unit_id: '', quantity: '', ordered_price: '' }

export function PurchaseOrderFormPage() {
  const { id } = useParams()
  const isEditing = !!id
  const navigate = useNavigate()

  const [suppliers, setSuppliers] = useState<Supplier[]>([])
  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [units, setUnits] = useState<Unit[]>([])
  const [isLoading, setIsLoading] = useState(isEditing)
  const [status, setStatus] = useState<PurchaseOrder['status']>('ordered')

  const [supplierId, setSupplierId] = useState('')
  const [warehouseId, setWarehouseId] = useState('')
  const [expectedDeliveryDate, setExpectedDeliveryDate] = useState('')
  const [items, setItems] = useState<ItemFormState[]>([{ ...emptyItem }])
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  const isEditable = !isEditing || status === 'ordered'
  
  const today = new Date();
  const todayFormatted = [
    today.getFullYear(),
    String(today.getMonth() + 1).padStart(2, '0'),
    String(today.getDate()).padStart(2, '0'),
  ].join('-');

  useEffect(() => {
    async function loadMasterData() {
      try {
        const [suppliersRes, warehousesRes, productsRes, unitsRes] = await Promise.all([
          api.get<Supplier[]>('/api/suppliers', { params: { status: 'active' } }),
          api.get<Warehouse[]>('/api/warehouses', { params: { status: 'active' } }),
          api.get<Product[]>('/api/products', { params: { status: 'active' } }),
          api.get<Unit[]>('/api/units'),
        ])
        setSuppliers(suppliersRes.data)
        setWarehouses(warehousesRes.data)
        setProducts(productsRes.data)
        setUnits(unitsRes.data)
      } catch {
        toast.error('Không thể tải dữ liệu nhà cung cấp/kho/sản phẩm.')
      }
    }
    loadMasterData()
  }, [])

  useEffect(() => {
    if (!isEditing) return
    async function loadPurchaseOrder() {
      setIsLoading(true)
      try {
        const { data } = await api.get<PurchaseOrder>(`/api/purchase-orders/${id}`)
        setSupplierId(String(data.supplier_id))
        setWarehouseId(String(data.warehouse_id))
        setExpectedDeliveryDate(data.expected_delivery_date ?? '')
        setStatus(data.status)
        setItems(
          (data.items ?? []).map((item) => ({
            product_id: String(item.product_id),
            unit_id: String(item.unit_id),
            quantity: item.quantity,
            ordered_price: item.ordered_price,
          }))
        )
      } catch {
        toast.error('Không thể tải đơn đặt hàng.')
      } finally {
        setIsLoading(false)
      }
    }
    loadPurchaseOrder()
  }, [id, isEditing])

  function updateItem(index: number, patch: Partial<ItemFormState>) {
    setItems((current) => current.map((item, i) => (i === index ? { ...item, ...patch } : item)))
  }

  function handleProductChange(index: number, productId: string) {
    const product = products.find((p) => String(p.id) === productId)
    updateItem(index, {
      product_id: productId,
      unit_id: product ? String(product.purchase_unit_id ?? product.unit_id) : '',
    })
  }

  function addItem() {
    setItems((current) => [...current, { ...emptyItem }])
  }

  function removeItem(index: number) {
    setItems((current) => (current.length > 1 ? current.filter((_, i) => i !== index) : current))
  }

  function itemError(index: number, field: keyof ItemFormState): string | undefined {
    return errors[`items.${index}.${field}`]?.[0]
  }

  const total = items.reduce(
    (sum, item) => sum + (Number(item.quantity) || 0) * (Number(item.ordered_price) || 0),
    0
  )

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      supplier_id: Number(supplierId),
      warehouse_id: Number(warehouseId),
      expected_delivery_date: expectedDeliveryDate || todayFormatted,
      items: items.map((item) => ({
        product_id: Number(item.product_id),
        unit_id: Number(item.unit_id),
        quantity: item.quantity,
        ordered_price: item.ordered_price,
      })),
    }

    try {
      if (isEditing) {
        await api.patch(`/api/purchase-orders/${id}`, { ...payload, reason: reason || null })
        toast.success('Đã cập nhật đơn đặt hàng.')
      } else {
        await api.post('/api/purchase-orders', payload)
        toast.success('Đã tạo đơn đặt hàng.')
      }
      navigate('/purchase-orders')
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
        toast.error('Dữ liệu chưa hợp lệ, vui lòng kiểm tra lại.')
      } else if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể lưu đơn đặt hàng.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  if (isLoading) {
    return <p className="text-muted-foreground">Đang tải...</p>
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">
          {isEditing ? 'Sửa đơn đặt hàng mua' : 'Thêm đơn đặt hàng mua'}
        </h1>
        {isEditing && (
          <Badge variant="outline" className={purchaseOrderStatusClassNames[status]}>
            {purchaseOrderStatusLabels[status]}
          </Badge>
        )}
      </div>

      {!isEditable && (
        <p className="text-sm text-muted-foreground">
          Đơn đã ở trạng thái "{purchaseOrderStatusLabels[status]}" nên không thể chỉnh sửa.
        </p>
      )}

      <form onSubmit={handleSubmit} className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        <aside className="rounded-xl border bg-card p-5 text-card-foreground shadow-sm lg:order-2 lg:sticky lg:top-4">
          <div className="mb-5">
            <h2 className="text-base font-semibold">Thông tin đơn hàng</h2>
            <p className="mt-1 text-sm text-muted-foreground">Thông tin nhà cung cấp và giao hàng</p>
          </div>
          <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="po-supplier">Nhà cung cấp</Label>
              <Select value={supplierId} onValueChange={setSupplierId} disabled={!isEditable}>
                <SelectTrigger id="po-supplier" className="w-full">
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
              {errors.supplier_id && (
                <p className="text-sm text-destructive">{errors.supplier_id[0]}</p>
              )}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="po-warehouse">Kho nhập</Label>
              <Select value={warehouseId} onValueChange={setWarehouseId} disabled={!isEditable}>
                <SelectTrigger id="po-warehouse" className="w-full">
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
              {errors.warehouse_id && (
                <p className="text-sm text-destructive">{errors.warehouse_id[0]}</p>
              )}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="po-expected-date">Ngày dự kiến giao</Label>
              <Input
                id="po-expected-date"
                type="date"
                value={expectedDeliveryDate?expectedDeliveryDate:todayFormatted}
                onChange={(e) => setExpectedDeliveryDate(e.target.value)}
                disabled={!isEditable}
              />
              {errors.expected_delivery_date && (
                <p className="text-sm text-destructive">{errors.expected_delivery_date[0]}</p>
              )}
            </div>
          </div>
          <div className="mt-6 border-t pt-5">
            <div className="flex items-baseline justify-between gap-3">
              <span className="text-sm text-muted-foreground">Tổng cộng</span>
              <span className="break-all text-right text-xl font-semibold tabular-nums">
                {formatMoney(total)}
              </span>
            </div>
            <div className="mt-5 flex gap-2">
              <Button
                type="button"
                variant="outline"
                className="flex-1"
                onClick={() => navigate('/purchase-orders')}
              >
                Hủy
              </Button>
              {isEditable && (
                <Button type="submit" className="flex-1" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang lưu...' : isEditing ? 'Lưu thay đổi' : 'Tạo đơn hàng'}
                </Button>
              )}
            </div>
          </div>
        </aside>

        <div className="min-w-0 space-y-4 lg:order-1">
          <section className="flex flex-col gap-4 rounded-xl bg-card text-card-foreground">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 className="text-base font-semibold">Danh sách sản phẩm</h2>
              <p className="mt-1 text-sm text-muted-foreground">Thông tin số lượng và đơn giá đặt hàng</p>
            </div>
            {isEditable && (
              <Button type="button" variant="outline" size="sm" onClick={addItem}>
                <Plus /> Thêm dòng
              </Button>
            )}
          </div>
          {errors.items && <p className="text-sm text-destructive">{errors.items[0]}</p>}

          <div className="overflow-hidden rounded-lg border">
            <Table className="min-w-[760px]">
              <TableHeader>
                <TableRow>
                  <TableHead>Sản phẩm</TableHead>
                  <TableHead className="w-40">Đơn vị</TableHead>
                  <TableHead className="w-32 text-right">Số lượng</TableHead>
                  <TableHead className="w-40 text-right">Đơn giá</TableHead>
                  <TableHead className="w-32 text-right">Thành tiền</TableHead>
                  {isEditable && <TableHead className="w-16" />}
                </TableRow>
              </TableHeader>
              <TableBody>
                {items.map((item, index) => (
                  <TableRow key={index}>
                    <TableCell>
                      <ReactSelect
                        options={products.map((p) => ({
                          value: String(p.id),
                          label: `${p.sku} — ${p.name}`,
                        }))}
                        value={
                          products
                            .filter((p) => String(p.id) === String(item.product_id))
                            .map((p) => ({
                              value: String(p.id),
                              label: `${p.sku} — ${p.name}`,
                            }))[0] ?? null
                        }
                        onChange={(option) =>
                          handleProductChange(index, option?.value ?? '')
                        }
                        isDisabled={!isEditable}
                        isSearchable
                        placeholder="Chọn sản phẩm"
                        menuPortalTarget={document.body}
                        menuPosition="fixed"
                        styles={{
                          control: (base) => ({
                            ...base,
                            minHeight: 36,
                            height: 36,
                            fontSize: 14,
                          }),
                          valueContainer: (base) => ({
                            ...base,
                            height: 36,
                            padding: '0 8px',
                          }),
                          indicatorsContainer: (base) => ({
                            ...base,
                            height: 36,
                          }),
                          menuPortal: (base) => ({
                            ...base,
                            zIndex: 9999,
                          }),
                        }}
                      />
                      {/* <Select
                        value={item.product_id}
                        onValueChange={(value) => handleProductChange(index, value)}
                        disabled={!isEditable}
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
                      </Select> */}
                      {itemError(index, 'product_id') && (
                        <p className="text-sm text-destructive">{itemError(index, 'product_id')}</p>
                      )}
                    </TableCell>
                    <TableCell>
                      <Select
                        value={item.unit_id}
                        onValueChange={(value) => updateItem(index, { unit_id: value })}
                        disabled={!isEditable}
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
                      {itemError(index, 'unit_id') && (
                        <p className="text-sm text-destructive">{itemError(index, 'unit_id')}</p>
                      )}
                    </TableCell>
                    <TableCell>
                      <Input
                        type="number"
                        step="any"
                        className="text-right"
                        value={Number(item.quantity)}
                        onChange={(e) => updateItem(index, { quantity: e.target.value })}
                        disabled={!isEditable}
                      />
                      {itemError(index, 'quantity') && (
                        <p className="text-sm text-destructive">{itemError(index, 'quantity')}</p>
                      )}
                    </TableCell>
                    <TableCell>
                      <Input
                        type="text"
                        className="text-right"
                        value={formatMoney(Number(item.ordered_price))}
                        onChange={(e) => updateItem(index, { ordered_price: e.target.value.replace(/\s/g, '') })}
                        disabled={!isEditable}
                      />
                      {itemError(index, 'ordered_price') && (
                        <p className="text-sm text-destructive">
                          {itemError(index, 'ordered_price')}
                        </p>
                      )}
                    </TableCell>
                    <TableCell className="text-right">
                      {formatMoney(Number(item.quantity) * Number(item.ordered_price))}
                    </TableCell>
                    {isEditable && (
                      <TableCell className="text-right">
                        <Button
                          type="button"
                          variant="outline"
                          size="icon-sm"
                          className="text-destructive hover:text-destructive-dark"
                          onClick={() => removeItem(index)}
                          disabled={items.length === 1}
                          aria-label={`Xóa dòng sản phẩm ${index + 1}`}
                        >
                          <Trash2 />
                        </Button>
                      </TableCell>
                    )}
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
          </section>

        {isEditing && isEditable && (
          <div className="flex flex-col gap-2 rounded-xl border bg-card p-5 text-card-foreground shadow-sm">
            <Label htmlFor="po-reason">Lý do thay đổi (tùy chọn)</Label>
            <Textarea
              id="po-reason"
              placeholder="Ví dụ: Nhà cung cấp điều chỉnh số lượng/giá..."
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
        )}
        </div>
      </form>
    </div>
  )
}
