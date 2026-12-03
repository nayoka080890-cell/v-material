import { useEffect, useState, type FormEvent } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { Product, PurchaseOrder, PurchaseOrderItem, PurchaseReceiving } from '@/lib/master-data-types'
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

interface CoilState {
  original_length: string
  original_weight: string
}

interface BundleState {
  bar_count: string
  weight: string
}

interface ItemState {
  receivedQuantity: string
  actualPrice: string
  coils: CoilState[]
  bundles: BundleState[]
}

function computeVanVolume(product: Product, receivedQuantity: string): number {
  const length = Number(product.length) || 0
  const width = Number(product.width) || 0
  const thickness = Number(product.thickness) || 0
  const quantity = Number(receivedQuantity) || 0
  return length * width * thickness * quantity
}

function computeLineAmount(product: Product, state: ItemState): number {
  const price = Number(state.actualPrice) || 0

  if (product.product_type === 'ton') {
    const totalWeight = state.coils.reduce((sum, c) => sum + (Number(c.original_weight) || 0), 0)
    return totalWeight * price
  }

  if (product.product_type === 'sat') {
    const totalWeight = state.bundles.reduce((sum, b) => sum + (Number(b.weight) || 0), 0)
    return totalWeight * price
  }

  if (product.product_type === 'van') {
    return computeVanVolume(product, state.receivedQuantity) * price
  }

  return (Number(state.receivedQuantity) || 0) * price
}

export function PurchaseReceivingFormPage() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()

  const [openOrders, setOpenOrders] = useState<PurchaseOrder[]>([])
  const [selectedPoId, setSelectedPoId] = useState(searchParams.get('purchase_order_id') ?? '')
  const [po, setPo] = useState<PurchaseOrder | null>(null)
  const [isLoadingPo, setIsLoadingPo] = useState(false)

  const [receivedDate, setReceivedDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [prepaidAmount, setPrepaidAmount] = useState('')
  const [paymentDueDate, setPaymentDueDate] = useState('')
  const [notes, setNotes] = useState('')
  const [itemStates, setItemStates] = useState<Record<number, ItemState>>({})
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (selectedPoId) return
    api
      .get<PurchaseOrder[]>('/api/purchase-orders')
      .then(({ data }) => {
        setOpenOrders(data.filter((o) => o.status === 'ordered' || o.status === 'partially_received'))
      })
      .catch(() => toast.error('Không thể tải danh sách đơn đặt hàng.'))
  }, [selectedPoId])

  useEffect(() => {
    if (!selectedPoId) return
    setIsLoadingPo(true)
    api
      .get<PurchaseOrder>(`/api/purchase-orders/${selectedPoId}`)
      .then(({ data }) => setPo(data))
      .catch(() => toast.error('Không thể tải đơn đặt hàng.'))
      .finally(() => setIsLoadingPo(false))
  }, [selectedPoId])

  useEffect(() => {
    if (!po) return
    const initial: Record<number, ItemState> = {}
    for (const item of po.items ?? []) {
      initial[item.id] = {
        receivedQuantity: item.quantity,
        actualPrice: item.ordered_price,
        coils: [{ original_length: '', original_weight: '' }],
        bundles: [{ bar_count: '', weight: '' }],
      }
    }
    setItemStates(initial)
  }, [po])

  function updateItemState(poItemId: number, patch: Partial<ItemState>) {
    setItemStates((current) => ({ ...current, [poItemId]: { ...current[poItemId], ...patch } }))
  }

  function addCoil(poItemId: number) {
    setItemStates((current) => ({
      ...current,
      [poItemId]: {
        ...current[poItemId],
        coils: [...current[poItemId].coils, { original_length: '', original_weight: '' }],
      },
    }))
  }

  function updateCoil(poItemId: number, index: number, patch: Partial<CoilState>) {
    setItemStates((current) => ({
      ...current,
      [poItemId]: {
        ...current[poItemId],
        coils: current[poItemId].coils.map((c, i) => (i === index ? { ...c, ...patch } : c)),
      },
    }))
  }

  function removeCoil(poItemId: number, index: number) {
    setItemStates((current) => ({
      ...current,
      [poItemId]: {
        ...current[poItemId],
        coils:
          current[poItemId].coils.length > 1
            ? current[poItemId].coils.filter((_, i) => i !== index)
            : current[poItemId].coils,
      },
    }))
  }

  function addBundle(poItemId: number) {
    setItemStates((current) => ({
      ...current,
      [poItemId]: {
        ...current[poItemId],
        bundles: [...current[poItemId].bundles, { bar_count: '', weight: '' }],
      },
    }))
  }

  function updateBundle(poItemId: number, index: number, patch: Partial<BundleState>) {
    setItemStates((current) => ({
      ...current,
      [poItemId]: {
        ...current[poItemId],
        bundles: current[poItemId].bundles.map((b, i) => (i === index ? { ...b, ...patch } : b)),
      },
    }))
  }

  function removeBundle(poItemId: number, index: number) {
    setItemStates((current) => ({
      ...current,
      [poItemId]: {
        ...current[poItemId],
        bundles:
          current[poItemId].bundles.length > 1
            ? current[poItemId].bundles.filter((_, i) => i !== index)
            : current[poItemId].bundles,
      },
    }))
  }

  const total = (po?.items ?? []).reduce((sum, item) => {
    const state = itemStates[item.id]
    if (!state || !item.product) return sum
    return sum + computeLineAmount(item.product, state)
  }, 0)
  const remaining = total - (Number(prepaidAmount) || 0)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (!po) return
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      purchase_order_id: po.id,
      received_date: receivedDate,
      prepaid_amount: prepaidAmount || undefined,
      payment_due_date: paymentDueDate || null,
      notes: notes || null,
      items: (po.items ?? []).map((item) => {
        const state = itemStates[item.id]
        const product = item.product as Product
        const base = { purchase_order_item_id: item.id, actual_price: state.actualPrice }

        if (product.product_type === 'ton') {
          return {
            ...base,
            coils: state.coils
              .filter((c) => c.original_length && c.original_weight)
              .map((c) => ({ original_length: c.original_length, original_weight: c.original_weight })),
          }
        }

        if (product.product_type === 'sat') {
          return {
            ...base,
            bundles: state.bundles
              .filter((b) => b.bar_count && b.weight)
              .map((b) => ({ bar_count: b.bar_count, weight: b.weight })),
          }
        }

        return { ...base, received_quantity: state.receivedQuantity }
      }),
    }

    try {
      const { data } = await api.post<PurchaseReceiving>('/api/purchase-receivings', payload)
      toast.success('Đã ghi nhận phiếu nhập hàng.')
      data.warnings?.forEach((warning) => toast.warning(warning))
      navigate(`/purchase-receivings/${data.id}`)
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
        toast.error('Dữ liệu chưa hợp lệ, vui lòng kiểm tra lại.')
      } else if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể ghi nhận phiếu nhập.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Nhận hàng</h1>

      {!selectedPoId && (
        <div className="flex max-w-sm flex-col gap-2">
          <Label htmlFor="receiving-purchase-order">Chọn đơn đặt hàng cần nhận</Label>
          <Select value={selectedPoId} onValueChange={setSelectedPoId}>
            <SelectTrigger id="receiving-purchase-order" className="w-full">
              <SelectValue placeholder="Chọn đơn đặt hàng" />
            </SelectTrigger>
            <SelectContent>
              {openOrders.map((o) => (
                <SelectItem key={o.id} value={String(o.id)}>
                  {o.code} — {o.supplier?.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      )}

      {isLoadingPo && <p className="text-muted-foreground">Đang tải...</p>}

      {po && (
        <form onSubmit={handleSubmit} className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
          <aside className="rounded-xl border bg-card p-5 text-card-foreground shadow-sm lg:order-2 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto">
            <div className="mb-5">
              <h2 className="text-base font-semibold">Thông tin nhận hàng</h2>
              <p className="mt-1 text-sm text-muted-foreground">Thông tin đơn hàng và kho nhận</p>
            </div>
            <dl className="mb-5 flex flex-col gap-4 text-sm">
              <div>
                <dt className="text-muted-foreground">Đơn đặt hàng</dt>
                <dd className="mt-1 break-words font-mono font-medium">{po.code}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Nhà cung cấp</dt>
                <dd className="mt-1 break-words font-medium">{po.supplier?.name ?? '—'}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Kho nhập</dt>
                <dd className="mt-1 break-words font-medium">{po.warehouse?.name ?? '—'}</dd>
              </div>
            </dl>
            <div className="flex flex-col gap-2">
              <Label htmlFor="received-date">Ngày nhận</Label>
              <Input
                id="received-date"
                type="date"
                required
                value={receivedDate}
                onChange={(e) => setReceivedDate(e.target.value)}
              />
              {errors.received_date && (
                <p className="text-sm text-destructive">{errors.received_date[0]}</p>
              )}
            </div>
            <div className="mt-6 space-y-3 border-t pt-5 text-sm">
              <div className="flex items-baseline justify-between gap-3">
                <span className="text-muted-foreground">Tổng tiền hàng</span>
                <span className="break-all text-right font-medium tabular-nums">{formatMoney(total)}</span>
              </div>
              {/* <div className="flex items-baseline justify-between gap-3">
                <span className="text-muted-foreground">Đã trả trước</span>
                <span className="break-all text-right tabular-nums">{formatMoney(Number(prepaidAmount) || 0)}</span>
              </div> */}
              <div className="flex flex-col gap-2 sm:col-span-2">
                  <Label htmlFor="prepaid-amount">Đã trả trước</Label>
                  <Input
                    id="prepaid-amount"
                    type="text"
                    value={formatMoney(Number(prepaidAmount))}
                    onChange={(e) => setPrepaidAmount(e.target.value.replace(/\s/g, ''))}
                  />
                  {errors.prepaid_amount && (
                    <p className="text-sm text-destructive">{errors.prepaid_amount[0]}</p>
                  )}
                </div>
                <div className="flex flex-col gap-2 sm:col-span-2">
                <Label htmlFor="notes">Ghi chú</Label>
                <Input id="notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
                {errors.notes && <p className="text-sm text-destructive">{errors.notes[0]}</p>}
              </div>
              <div className="flex items-baseline justify-between gap-3 border-t pt-3">
                <span className="text-muted-foreground">Còn phải trả</span>
                <span className="break-all text-right text-xl font-semibold tabular-nums">{formatMoney(remaining)}</span>
              </div>
              
            </div>
            <div className="mt-5 flex gap-2">
              <Button type="button" variant="outline" className="flex-1" onClick={() => navigate('/purchase-orders')}>
                Hủy
              </Button>
              <Button type="submit" className="flex-1" disabled={isSubmitting}>
                {isSubmitting ? 'Đang lưu...' : 'Nhận hàng'}
              </Button>
            </div>
            {/* <section className="rounded-xl border bg-card p-5 text-card-foreground shadow-sm">
              <h2 className="text-base font-semibold">Thanh toán và ghi chú</h2>
              <div className="mt-4 grid gap-4 sm:grid-cols-2">
                <div className="flex flex-col gap-2">
                  <Label htmlFor="prepaid-amount">Đã trả trước</Label>
                  <Input
                    id="prepaid-amount"
                    type="text"
                    value={formatMoney(Number(prepaidAmount))}
                    onChange={(e) => setPrepaidAmount(e.target.value.replace(/\s/g, ''))}
                  />
                  {errors.prepaid_amount && (
                    <p className="text-sm text-destructive">{errors.prepaid_amount[0]}</p>
                  )}
                </div>
                <div className="flex flex-col gap-2">
                  <Label htmlFor="payment-due-date">Hạn thanh toán tiếp theo</Label>
                  <Input
                    id="payment-due-date"
                    type="date"
                    value={paymentDueDate}
                    onChange={(e) => setPaymentDueDate(e.target.value)}
                  />
                  {errors.payment_due_date && (
                    <p className="text-sm text-destructive">{errors.payment_due_date[0]}</p>
                  )}
                </div>
                <div className="flex flex-col gap-2 sm:col-span-2">
                  <Label htmlFor="notes">Ghi chú</Label>
                  <Input id="notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
                  {errors.notes && <p className="text-sm text-destructive">{errors.notes[0]}</p>}
                </div>
              </div>
            </section> */}
          </aside>

          <div className="min-w-0 space-y-6 lg:order-1">
            <section className="flex flex-col gap-4">
              <div>
                <h2 className="text-base font-semibold">Chi tiết nhận hàng</h2>
                <p className="mt-1 text-sm text-muted-foreground">Kiểm tra số lượng và đơn giá thực tế</p>
              </div>
              {errors.items && <p className="text-sm text-destructive">{errors.items[0]}</p>}
              {(po.items ?? []).map((item) => renderItemBlock(item))}
            </section>

          </div>
        </form>
      )}
    </div>
  )

  function renderItemBlock(item: PurchaseOrderItem) {
    const product = item.product
    const state = itemStates[item.id]
    if (!product || !state) return null

    const lineAmount = computeLineAmount(product, state)

    return (
      <div key={item.id} className="flex flex-col gap-4 rounded-xl bg-card text-card-foreground">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="min-w-0">
            <p className="font-medium">
              {product.sku} — {product.name}
            </p>
            <p className="text-sm text-muted-foreground">
              Đã đặt: {Number(item.quantity)} {item.unit?.symbol}
            </p>
          </div>
          <p className="text-sm font-semibold tabular-nums">Thành tiền: {formatMoney(lineAmount)}</p>
        </div>

        {(product.product_type === 'standard' || product.product_type === 'van') && (
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="flex flex-col gap-2">
              <Label>{product.product_type === 'van' ? 'Số tấm nhận' : 'Số lượng nhận'}</Label>
              <Input
                type="number"
                step="any"
                value={state.receivedQuantity}
                onChange={(e) => updateItemState(item.id, { receivedQuantity: e.target.value })}
              />
            </div>
            <div className="flex flex-col gap-2">
              <Label>{product.product_type === 'van' ? 'Đơn giá / m³' : 'Đơn giá thực tế'}</Label>
              <Input
                type="text"
                value={formatMoney(Number(state.actualPrice))}
                onChange={(e) => updateItemState(item.id, { actualPrice: e.target.value.replace(/\s/g, '') })}
              />
            </div>
            {product.product_type === 'van' && (
              <p className="text-sm text-muted-foreground sm:col-span-2">
                Khối: {formatMoney(computeVanVolume(product, state.receivedQuantity))} m³
              </p>
            )}
          </div>
        )}

        {product.product_type === 'ton' && (
          <div className="flex flex-col gap-2">
            <div className="flex items-center justify-between">
              <Label>Chi tiết từng cuộn</Label>
              <Button type="button" variant="outline" size="sm" onClick={() => addCoil(item.id)}>
                <Plus /> Thêm cuộn
              </Button>
            </div>
            <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 text-sm font-medium text-muted-foreground">
              <span>Chiều dài (m)</span>
              <span>Trọng lượng (kg)</span>
              <span />
            </div>
            {state.coils.map((coil, index) => (
              <div key={index} className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-center gap-2">
                <Input
                  type="number"
                  step="any"
                  value={coil.original_length}
                  onChange={(e) => updateCoil(item.id, index, { original_length: e.target.value })}
                />
                <Input
                  type="number"
                  step="any"
                  value={coil.original_weight}
                  onChange={(e) => updateCoil(item.id, index, { original_weight: e.target.value })}
                />
                <Button
                  type="button"
                  variant="outline"
                  size="icon-sm"
                  className="text-destructive hover:text-destructive-dark"
                  onClick={() => removeCoil(item.id, index)}
                  disabled={state.coils.length === 1}
                  aria-label={`Xóa cuộn ${index + 1} của ${product.name}`}
                >
                  <Trash2 />
                </Button>
              </div>
            ))}
            <div className="flex max-w-xs flex-col gap-2">
              <Label>Đơn giá / kg</Label>
              <Input
                type="text"
                value={formatMoney(Number(state.actualPrice))}
                onChange={(e) => updateItemState(item.id, { actualPrice: e.target.value.replace(/\s/g, '') })}
              />
            </div>
            <p className="text-sm text-muted-foreground">
              Tổng trọng lượng: {formatMoney(state.coils.reduce((s, c) => s + (Number(c.original_weight) || 0), 0))} kg
            </p>
          </div>
        )}

        {product.product_type === 'sat' && (
          <div className="flex flex-col gap-2">
            <div className="flex items-center justify-between">
              <Label>Chi tiết từng bó</Label>
              <Button type="button" variant="outline" size="sm" onClick={() => addBundle(item.id)}>
                <Plus /> Thêm bó
              </Button>
            </div>
            <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_2rem] gap-2 text-sm font-medium text-muted-foreground">
              <span>Số cây</span>
              <span>Cân nặng cả bó (kg)</span>
              <span>Đơn giá / kg</span>
              <span />
            </div>
            {state.bundles.map((bundle, index) => (
              <div key={index} className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_2rem] items-center gap-2">
                <Input
                  type="number"
                  step="any"
                  aria-label={`Số cây bó ${index + 1} của ${product.name}`}
                  value={bundle.bar_count}
                  onChange={(e) => updateBundle(item.id, index, { bar_count: e.target.value })}
                />
                <Input
                  type="number"
                  step="any"
                  aria-label={`Cân nặng bó ${index + 1} của ${product.name} (kg)`}
                  value={bundle.weight}
                  onChange={(e) => updateBundle(item.id, index, { weight: e.target.value })}
                />
                <Input
                  type="text"
                  aria-label={`Đơn giá mỗi kg của ${product.name}, bó ${index + 1}`}
                  value={formatMoney(Number(state.actualPrice))}
                  readOnly
                  className="bg-muted"
                />
                <Button
                  type="button"
                  variant="outline"
                  size="icon-sm"
                  className="text-destructive hover:text-destructive-dark"
                  onClick={() => removeBundle(item.id, index)}
                  disabled={state.bundles.length === 1}
                  aria-label={`Xóa bó ${index + 1} của ${product.name}`}
                >
                  <Trash2 />
                </Button>
              </div>
            ))}
            <p className="text-sm text-muted-foreground">
              Tổng số cây: {formatMoney(state.bundles.reduce((s, b) => s + (Number(b.bar_count) || 0), 0))} — Tổng cân
              nặng: {formatMoney(state.bundles.reduce((s, b) => s + (Number(b.weight) || 0), 0))} kg
            </p>
          </div>
        )}
      </div>
    )
  }
}
