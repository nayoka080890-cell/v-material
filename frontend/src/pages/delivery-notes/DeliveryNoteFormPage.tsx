import { Fragment, useEffect, useState, type FormEvent } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import api from '@/lib/api'
import { cn } from '@/lib/utils'
import type { Product, SalesOrder, SalesOrderItem, Warehouse } from '@/lib/master-data-types'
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

import { formatMoney } from '@/utils/format'

export function DeliveryNoteFormPage() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()

  const [salesOrders, setSalesOrders] = useState<SalesOrder[]>([])
  const [salesOrderId, setSalesOrderId] = useState(searchParams.get('sales_order_id') ?? '')
  const [salesOrder, setSalesOrder] = useState<SalesOrder | null>(null)
  const [isLoadingSo, setIsLoadingSo] = useState(false)

  const [warehouses, setWarehouses] = useState<Warehouse[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [warehouseId, setWarehouseId] = useState('')
  const [deliveredDate, setDeliveredDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [notes, setNotes] = useState('')

  const [quantities, setQuantities] = useState<Record<number, string>>({})
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (warehouses.length > 0 && !warehouseId) {
      setWarehouseId(String(warehouses[0].id))
    }
  }, [warehouses, warehouseId])

  useEffect(() => {
    api
      .get<Warehouse[]>('/api/warehouses', { params: { status: 'active' } })
      .then(({ data }) => setWarehouses(data))
      .catch(() => toast.error('Không thể tải danh sách kho.'))
    api
      .get<Product[]>('/api/products')
      .then(({ data }) => setProducts(data))
      .catch(() => toast.error('Không thể tải danh sách sản phẩm.'))
  }, [])

  useEffect(() => {
    if (salesOrderId) return
    api
      .get<SalesOrder[]>('/api/delivery-notes/sales-orders')
      .then(({ data }) => setSalesOrders(data))
      .catch(() => toast.error('Không thể tải danh sách đơn bán hàng.'))
  }, [salesOrderId])

  useEffect(() => {
    if (!salesOrderId) return
    setIsLoadingSo(true)
    api
      .get<SalesOrder>(`/api/delivery-notes/sales-orders/${salesOrderId}`)
      .then(({ data }) => setSalesOrder(data))
      .catch(() => toast.error('Không thể tải đơn bán hàng.'))
      .finally(() => setIsLoadingSo(false))
  }, [salesOrderId])

  function isTonProduct(productId: number): boolean {
    return products.find((p) => p.id === productId)?.product_type === 'ton'
  }

  function updateQuantity(soItemId: number, value: string) {
    setQuantities((current) => ({ ...current, [soItemId]: value }))
  }

  // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md — Phiếu giao hàng luôn giao đúng cuộn đã chốt từ lúc lập Sales
  // Order (mỗi dòng SO tôn luôn đúng 1 nguồn), không còn "Gợi ý nguồn"/chọn lại cuộn khác ở đây nữa.
  function committedTonSourceFor(soItem: SalesOrderItem) {
    return soItem.sources?.[0]?.inventory_source
  }

  const deliverableItems = (salesOrder?.items ?? []).filter(
    (item) => Number(item.remaining_quantity ?? item.quantity) > 0
  )

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    const items = deliverableItems
      .filter((item) => Number(quantities[item.id]) > 0)
      .map((item) => ({
        sales_order_item_id: item.id,
        quantity: quantities[item.id],
      }))

    if (items.length === 0) {
      toast.error('Nhập số lượng giao cho ít nhất một sản phẩm.')
      return
    }

    setIsSubmitting(true)
    setErrors({})

    try {
      const { data } = await api.post('/api/delivery-notes', {
        sales_order_id: Number(salesOrderId),
        warehouse_id: Number(warehouseId),
        delivered_date: deliveredDate,
        notes: notes || null,
        items,
      })
      toast.success('Đã tạo phiếu giao hàng.')
      navigate(`/delivery-notes/${data.id}`)
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
        toast.error('Dữ liệu chưa hợp lệ, vui lòng kiểm tra lại.')
      } else if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể tạo phiếu giao hàng.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Thêm phiếu giao hàng</h1>

      <form onSubmit={handleSubmit} className="flex flex-col gap-4">
        <div className="grid grid-cols-3 gap-4">
          <div className="flex flex-col gap-2">
            <Label>Đơn bán hàng</Label>
            <Select value={salesOrderId} onValueChange={setSalesOrderId}>
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn đơn bán hàng" />
              </SelectTrigger>
              <SelectContent>
                {salesOrders.map((so) => (
                  <SelectItem key={so.id} value={String(so.id)}>
                    {so.code} — {so.customer?.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.sales_order_id && (
              <p className="text-sm text-destructive">{errors.sales_order_id[0]}</p>
            )}
          </div>
          <div className="flex flex-col gap-2">
            <Label>Kho giao hàng</Label>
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
            {errors.warehouse_id && (
              <p className="text-sm text-destructive">{errors.warehouse_id[0]}</p>
            )}
          </div>
          <div className="flex flex-col gap-2">
            <Label htmlFor="dn-date">Ngày giao</Label>
            <Input
              id="dn-date"
              type="date"
              value={deliveredDate}
              onChange={(e) => setDeliveredDate(e.target.value)}
            />
          </div>
        </div>

        <div className="flex flex-col gap-2">
          <Label htmlFor="dn-notes">Ghi chú</Label>
          <Input id="dn-notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
        </div>

        {isLoadingSo && <p className="text-muted-foreground">Đang tải đơn bán hàng...</p>}

        {salesOrder && !isLoadingSo && (
          <div className="flex flex-col gap-2">
            <Label>Danh sách sản phẩm cần giao</Label>
            {errors.items && <p className="text-sm text-destructive">{errors.items[0]}</p>}

            {deliverableItems.length === 0 && (
              <p className="text-sm text-muted-foreground">Đơn hàng này đã được giao đủ số lượng.</p>
            )}

            <div className="border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Sản phẩm</TableHead>
                    <TableHead className="w-32 text-right">Đã đặt</TableHead>
                    <TableHead className="w-32 text-right">Đã giao</TableHead>
                    <TableHead className="w-32 text-right">Còn lại</TableHead>
                    <TableHead className="w-40 text-right">Số lượng giao</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {deliverableItems.map((item) => (
                    <Fragment key={item.id}>
                      <TableRow>
                        <TableCell>
                          {item.product?.sku} — {item.product?.name}
                        </TableCell>
                        <TableCell className="text-right">{formatMoney(Number(item.quantity))}</TableCell>
                        <TableCell className="text-right">
                          {formatMoney(Number(item.delivered_quantity ?? 0))}
                        </TableCell>
                        <TableCell className="text-right">
                          {formatMoney(Number(item.remaining_quantity ?? item.quantity))}
                        </TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            step="any"
                            className="text-right"
                            value={quantities[item.id] ?? ''}
                            onChange={(e) => updateQuantity(item.id, e.target.value)}
                          />
                        </TableCell>
                      </TableRow>
                      {isTonProduct(item.product_id) && Number(quantities[item.id]) > 0 && (
                        <TableRow>
                          <TableCell colSpan={5} className="bg-muted/30 py-1">
                            {(() => {
                              const source = committedTonSourceFor(item)
                              if (!source) {
                                return (
                                  <p className="text-xs text-destructive">
                                    Dòng này chưa có nguồn (cuộn) đã chọn từ lúc lập đơn bán hàng — không
                                    thể giao, vui lòng kiểm tra lại đơn bán hàng.
                                  </p>
                                )
                              }
                              const insufficient =
                                Number(quantities[item.id]) > Number(source.remaining_length)
                              return (
                                <p className={cn('text-xs', insufficient ? 'text-destructive' : 'text-muted-foreground')}>
                                  Giao từ cuộn <span className="font-medium">{source.code}</span> — còn{' '}
                                  {formatMoney(Number(source.remaining_length))}m (đã chốt từ lúc lập đơn
                                  bán hàng, không thể đổi cuộn khác ở đây).
                                  {insufficient && ' Cuộn không còn đủ để giao số lượng này.'}
                                </p>
                              )
                            })()}
                          </TableCell>
                        </TableRow>
                      )}
                    </Fragment>
                  ))}
                </TableBody>
              </Table>
            </div>
          </div>
        )}

        <div className="flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={() => navigate('/delivery-notes')}>
            Hủy
          </Button>
          <Button type="submit" disabled={isSubmitting || !salesOrder}>
            {isSubmitting ? 'Đang lưu...' : 'Lưu'}
          </Button>
        </div>
      </form>
    </div>
  )
}
