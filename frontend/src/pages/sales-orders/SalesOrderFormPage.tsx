import { Fragment, useEffect, useRef, useState, type FormEvent } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Plus, Scissors, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import { cn } from '@/lib/utils'
import type { Customer, InventorySourceCoil, Product, SalesOrder, TonProcessing, Unit } from '@/lib/master-data-types'
import {
  salesOrderStatusClassNames,
  salesOrderStatusLabels,
} from '@/lib/sales-order-status'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Checkbox } from '@/components/ui/checkbox'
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
import { TonCutDialog } from '@/components/TonCutDialog'

interface ItemFormState {
  product_id: string
  unit_id: string
  quantity: string
  selling_price: string
  discount: string
}

// Task 15 & 16: advisory-only pricing/stock info fetched per line from /api/sales-orders/pricing-info.
interface PricingInfo {
  suggestedPrice: string | null
  recentCustomerPrice: string | null
  availableQuantity: string | null
}

// Task 17: tôn source allocation — 1 dòng tôn tham chiếu đúng 1 cuộn/lô cụ thể (inventory source).
// PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.1: không còn ghép nhiều cuộn vào 1 dòng nữa.
interface SourceRow {
  inventory_source_id: string
  code: string
  remaining_length: string
  quantity: string
}

const emptyItem: ItemFormState = {
  product_id: '',
  unit_id: '',
  quantity: '',
  selling_price: '',
  discount: '',
}

import { formatMoney } from '@/utils/format'

// Reindex a per-item-index map after a row is removed from the items array, keeping entries aligned.
function reindexAfterRemoval<T>(map: Record<number, T>, removedIndex: number): Record<number, T> {
  const next: Record<number, T> = {}
  Object.entries(map).forEach(([key, value]) => {
    const i = Number(key)
    if (i < removedIndex) next[i] = value
    else if (i > removedIndex) next[i - 1] = value
  })
  return next
}

export function SalesOrderFormPage() {
  const { id } = useParams()
  const isEditing = !!id
  const navigate = useNavigate()

  const [customers, setCustomers] = useState<Customer[]>([])
  const [products, setProducts] = useState<Product[]>([])
  const [units, setUnits] = useState<Unit[]>([])
  const [isLoading, setIsLoading] = useState(isEditing)
  const [status, setStatus] = useState<SalesOrder['status']>('pending')

  const [customerId, setCustomerId] = useState('')
  const [notes, setNotes] = useState('')
  const [items, setItems] = useState<ItemFormState[]>([{ ...emptyItem }])
  const [pricingInfo, setPricingInfo] = useState<Record<number, PricingInfo>>({})
  const [itemSources, setItemSources] = useState<Record<number, SourceRow[]>>({})
  // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.1 — select gộp "Sản phẩm + Cuộn": danh sách cuộn/lô tôn
  // còn tồn, dùng để liệt kê trực tiếp trong ô "Sản phẩm" (thay cho chọn Product rồi mới chọn Nguồn).
  const [tonSources, setTonSources] = useState<InventorySourceCoil[]>([])
  // tasks_addition/phase07/task_30.md — nút "Cắt tôn" ngay trong Sales Order: map index dòng -> id bản
  // ghi TonProcessing vừa tạo (chưa gắn đơn), để biết cần Hủy/rollback nếu dòng bị xóa hoặc không lưu.
  const [cutDialogOpen, setCutDialogOpen] = useState(false)
  const [cutProcessingByIndex, setCutProcessingByIndex] = useState<Record<number, number>>({})
  const cutProcessingByIndexRef = useRef(cutProcessingByIndex)
  cutProcessingByIndexRef.current = cutProcessingByIndex
  const hasSubmittedRef = useRef(false)
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  // Thanh toán ngay khi lập phiếu bán (chỉ áp dụng lúc tạo mới) — không cần chọn "thanh toán sau" riêng:
  // để trống/0 ô "Khách trả" nghĩa là thanh toán sau; số tiền ít hơn tổng tự hiểu là đặt cọc/trả một phần.
  const [amountPaid, setAmountPaid] = useState('')
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'transfer'>('cash')
  // Mặc định tự động tạo Delivery Note (trạng thái "Chờ giao") ngay sau khi lưu đơn — tick "Giao hàng
  // sau" để bỏ qua bước này, tự tạo phiếu giao hàng thủ công ở trang riêng khi hàng thực sự sẵn sàng giao.
  const [deliverLater, setDeliverLater] = useState(false)

  const isEditable = !isEditing || status === 'pending'

  // tasks_addition/phase07/task_30.md — nếu rời trang (điều hướng trong app, đóng tab, tải lại) mà có
  // dòng vừa "Cắt tôn" nhưng CHƯA lưu đơn, phải cảnh báo/tự hoàn tác để không "mồ côi" tồn kho đã cắt.
  useEffect(() => {
    function handleBeforeUnload(event: BeforeUnloadEvent) {
      if (Object.keys(cutProcessingByIndexRef.current).length === 0 || hasSubmittedRef.current) return
      event.preventDefault()
      event.returnValue = ''
    }
    window.addEventListener('beforeunload', handleBeforeUnload)
    return () => {
      window.removeEventListener('beforeunload', handleBeforeUnload)
      // Điều hướng trong app (unmount): tự động Hủy các lần "Cắt tôn" chưa gắn vào đơn đã lưu.
      if (!hasSubmittedRef.current) {
        Object.values(cutProcessingByIndexRef.current).forEach((processingId) => {
          api.post(`/api/ton-processings/${processingId}/cancel`, {
            reason: 'Rời trang Sales Order trước khi lưu đơn',
          }).catch(() => {
            // Best-effort: nếu hoàn tác thất bại, nhân viên vẫn có thể tự Hủy thủ công ở trang Gia công tôn.
          })
        })
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  useEffect(() => {
    async function loadMasterData() {
      try {
        const [customersRes, productsRes, unitsRes, tonSourcesRes] = await Promise.all([
          api.get<Customer[]>('/api/customers', { params: { status: 'active' } }),
          api.get<Product[]>('/api/products', { params: { status: 'active' } }),
          api.get<Unit[]>('/api/units'),
          api.get<InventorySourceCoil[]>('/api/inventory/sources'),
        ])
        setCustomers(customersRes.data)
        setProducts(productsRes.data)
        setUnits(unitsRes.data)
        // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.1 — chỉ cuộn/lô tôn mới xuất hiện trong select gộp
        // "Sản phẩm + Cuộn"; `/api/inventory/sources` đã lọc remaining_length > 0 sẵn ở backend.
        setTonSources(tonSourcesRes.data.filter((s) => s.product?.product_type === 'ton'))
      } catch {
        toast.error('Không thể tải dữ liệu khách hàng/sản phẩm.')
      }
    }
    loadMasterData()
  }, [])

  useEffect(() => {
    if (!isEditing) return
    async function loadSalesOrder() {
      setIsLoading(true)
      try {
        const { data } = await api.get<SalesOrder>(`/api/sales-orders/${id}`)
        setCustomerId(String(data.customer_id))
        setNotes(data.notes ?? '')
        setStatus(data.status)
        const loadedItems = (data.items ?? []).map((item) => ({
          product_id: String(item.product_id),
          unit_id: String(item.unit_id),
          quantity: item.quantity,
          selling_price: item.selling_price,
          discount: item.discount,
        }))
        setItems(loadedItems)
        loadedItems.forEach((item, index) => fetchPricingInfo(index, item.product_id, String(data.customer_id)))

        // Task 17: nạp lại danh sách cuộn tôn đã chọn trước đó (nếu có).
        const loadedSources: Record<number, SourceRow[]> = {}
        ;(data.items ?? []).forEach((item, index) => {
          if (item.sources && item.sources.length > 0) {
            loadedSources[index] = item.sources.map((s) => ({
              inventory_source_id: String(s.inventory_source_id),
              code: s.inventory_source?.code ?? '',
              remaining_length: s.inventory_source?.remaining_length ?? '0',
              quantity: s.quantity,
            }))
          }
        })
        setItemSources(loadedSources)
      } catch {
        toast.error('Không thể tải đơn bán hàng.')
      } finally {
        setIsLoading(false)
      }
    }
    loadSalesOrder()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, isEditing])

  // Task 15/16: advisory suggested price, recent customer price and stock availability for one line.
  // Failures are swallowed — this info is a reference only and must never block order entry (BR-005/BR-006/BR-007).
  // autoFillPrice: chỉ điền giá bán = giá đề xuất khi vừa chọn sản phẩm mới, không áp dụng khi chỉ đổi
  // khách hàng (refresh giá gần nhất) hoặc khi tải lại đơn đã có sẵn giá bán thực tế.
  async function fetchPricingInfo(
    index: number,
    productId: string,
    customerIdValue: string,
    autoFillPrice = false
  ) {
    if (!productId) {
      setPricingInfo((current) => {
        const next = { ...current }
        delete next[index]
        return next
      })
      return
    }
    try {
      const { data } = await api.get('/api/sales-orders/pricing-info', {
        params: {
          product_id: Number(productId),
          ...(customerIdValue ? { customer_id: Number(customerIdValue) } : {}),
        },
      })
      setPricingInfo((current) => ({
        ...current,
        [index]: {
          suggestedPrice: data.suggested_price,
          recentCustomerPrice: data.recent_customer_price,
          availableQuantity: data.available_quantity,
        },
      }))
      if (autoFillPrice && data.suggested_price) {
        updateItem(index, { selling_price: data.suggested_price })
      }
    } catch {
      // Advisory only — ignore errors.
    }
  }

  // Giá gần nhất của khách phụ thuộc vào customer đang chọn, nên phải làm mới mỗi khi đổi khách hàng.
  useEffect(() => {
    items.forEach((item, index) => {
      if (item.product_id) {
        fetchPricingInfo(index, item.product_id, customerId)
      }
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [customerId])

  function updateItem(index: number, patch: Partial<ItemFormState>) {
    setItems((current) => current.map((item, i) => (i === index ? { ...item, ...patch } : item)))
  }

  function handleProductChange(index: number, productId: string) {
    const product = products.find((p) => String(p.id) === productId)
    updateItem(index, {
      product_id: productId,
      unit_id: product ? String(product.sale_unit_id ?? product.unit_id) : '',
    })
    fetchPricingInfo(index, productId, customerId, true)
    // Nguồn (cuộn) đã chọn thuộc sản phẩm cũ, không còn hợp lệ khi đổi sản phẩm.
    setItemSources((current) => ({ ...current, [index]: [] }))
  }

  function addItem() {
    setItems((current) => [...current, { ...emptyItem }])
  }

  function removeItem(index: number) {
    if (items.length === 1) return
    // tasks_addition/phase07/task_30.md — nếu dòng vừa xóa đến từ "Cắt tôn" và chưa lưu đơn, phải Hủy
    // lại đúng lần gia công đó để hoàn trả tồn kho (tránh "mồ côi" tồn kho đã cắt nhưng không bán).
    const processingId = cutProcessingByIndex[index]
    if (processingId) {
      api
        .post(`/api/ton-processings/${processingId}/cancel`, { reason: 'Xóa dòng khỏi Hóa đơn bán hàng trước khi lưu' })
        .then(() => toast.info('Đã hoàn tác lần Cắt tôn vừa xóa.'))
        .catch(() => toast.error('Không thể hoàn tác lần Cắt tôn vừa xóa — vui lòng kiểm tra lại ở trang Gia công tôn.'))
    }

    setItems((current) => current.filter((_, i) => i !== index))
    // Re-index the per-row maps so they stay aligned with the shifted rows.
    setPricingInfo((current) => reindexAfterRemoval(current, index))
    setItemSources((current) => reindexAfterRemoval(current, index))
    setCutProcessingByIndex((current) => reindexAfterRemoval(current, index))
  }

  // tasks_addition/phase07/task_30.md — sau khi popup "Cắt tôn" xác nhận xong (tạo/cộng tồn kho NGAY,
  // dùng đúng API Gia công tôn), tự động thêm 1 dòng vào bảng sản phẩm bán, điền sẵn Product/Quantity/Nguồn.
  async function handleCutSaved(processing: TonProcessing) {
    const newIndex = items.length
    const outputProduct = processing.output_product
    const outputSourceCode = processing.output_inventory_source?.code ?? ''

    setItems((current) => [
      ...current,
      {
        product_id: String(processing.output_product_id),
        unit_id: String(outputProduct?.sale_unit_id ?? outputProduct?.unit_id ?? ''),
        quantity: processing.quantity_produced,
        selling_price: outputProduct && Number(outputProduct.selling_price) > 0 ? outputProduct.selling_price : '',
        discount: '0',
      },
    ])
    setItemSources((current) => ({
      ...current,
      [newIndex]: [
        {
          inventory_source_id: String(processing.output_inventory_source_id),
          code: outputSourceCode,
          remaining_length: processing.quantity_produced,
          quantity: processing.quantity_produced,
        },
      ],
    }))
    setCutProcessingByIndex((current) => ({ ...current, [newIndex]: processing.id }))
    // Product vừa sinh ra có thể chưa có trong danh sách đã tải lúc vào trang (vd Product mới tạo lần
    // đầu) — bổ sung ngay để select gộp "Sản phẩm + Cuộn" và các chỗ check `isTonProduct`/`isCutTonProduct`
    // nhận diện đúng dòng vừa thêm. (Không cần thêm cuộn vào `tonSources` — API Gia công tôn không trả
    // kèm `product`/`warehouse` của `output_inventory_source`; `tonSelectOptionsFor` đã tự fallback
    // dựng nhãn từ `itemSources` + `products` cho đúng cuộn vừa chọn của dòng này.)
    if (outputProduct && !products.some((p) => p.id === outputProduct.id)) {
      setProducts((current) => [...current, outputProduct])
    }
    await fetchPricingInfo(newIndex, String(processing.output_product_id), customerId, false)
    toast.success(`Đã thêm dòng "${outputProduct?.name ?? ''}" từ Cắt tôn.`)
  }

  function isTonProduct(productId: string): boolean {
    return products.find((p) => String(p.id) === productId)?.product_type === 'ton'
  }

  // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.2 — mode bán (kg nguyên cuộn / mét tôn đã cắt) tự suy ra
  // theo đúng cuộn/lô đã chọn trong select gộp: lô có `length` (độ dài/tấm) → bán theo mét; ngược lại
  // (cuộn gốc chưa cắt) → luôn bán nguyên cuộn theo kg. Không còn bước đổi "Đơn vị" tay nữa.
  function isCutTonProduct(productId: string): boolean {
    const product = products.find((p) => String(p.id) === productId)
    return !!product && product.product_type === 'ton' && Number(product.length) > 0
  }

  // Select gộp "Sản phẩm + Cuộn" (mục 3.1): mỗi lựa chọn là 1 cuộn/lô cụ thể còn tồn, nhãn hiển thị
  // giống hệt popup "Cắt tôn" (`TonCutDialog`). Luôn ưu tiên hiển thị lại đúng cuộn đang chọn của dòng
  // này dù nó không còn (hoặc chưa) nằm trong danh sách còn tồn mới nhất — tránh mất lựa chọn khi sửa đơn.
  function tonSelectOptionsFor(index: number): { value: string; label: string }[] {
    const options = tonSources.map((s) => ({
      value: `s-${s.id}`,
      label: `${s.product?.name ?? ''} — ${s.code} (${s.warehouse?.name ?? ''}) — còn ${formatMoney(Number(s.remaining_length))}m`,
    }))
    const selected = itemSources[index]?.[0]
    if (selected && !options.some((o) => o.value === `s-${selected.inventory_source_id}`)) {
      const product = products.find((p) => String(p.id) === items[index].product_id)
      options.unshift({
        value: `s-${selected.inventory_source_id}`,
        label: `${product?.name ?? ''} — ${selected.code} — còn ${formatMoney(Number(selected.remaining_length))}m`,
      })
    }
    return options
  }

  // Giá trị đang chọn của select gộp "Sản phẩm" — dòng tôn hiển thị theo cuộn/lô (s-<id>), dòng
  // thường hiển thị theo Product (p-<id>).
  function productSelectValueFor(index: number): string {
    const item = items[index]
    if (!item.product_id) return ''
    if (isTonProduct(item.product_id)) {
      const selected = itemSources[index]?.[0]
      return selected ? `s-${selected.inventory_source_id}` : ''
    }
    return `p-${item.product_id}`
  }

  function handleProductSelectChange(index: number, value: string) {
    if (value.startsWith('p-')) {
      handleProductChange(index, value.slice(2))
    } else if (value.startsWith('s-')) {
      handleTonSourceChange(index, value.slice(2))
    }
  }

  // Chọn 1 cuộn/lô tôn ngay trong ô "Sản phẩm" — quyết định đồng thời Product, Đơn vị (tự suy ra) và
  // Nguồn (đúng cuộn/lô vừa chọn), không cần bước nào khác nữa.
  function handleTonSourceChange(index: number, sourceIdStr: string) {
    const source = tonSources.find((s) => String(s.id) === sourceIdStr)
    if (!source || !source.product) return
    const product = source.product
    const isCut = Number(product.length) > 0
    const unitId = isCut ? product.sale_unit_id : product.purchase_unit_id

    let quantity = ''
    if (!isCut) {
      // Cuộn gốc chưa cắt: luôn bán nguyên cuộn theo kg — tự điền estimated weight (overview/06 §23).
      const remaining = Number(source.remaining_length)
      const originalLength = Number(source.original_length)
      const originalWeight = Number(source.original_weight)
      const estimatedWeight = originalLength > 0 ? (remaining / originalLength) * originalWeight : 0
      quantity = String(Math.round(estimatedWeight * 1000) / 1000)
    }

    updateItem(index, {
      product_id: String(product.id),
      unit_id: unitId ? String(unitId) : '',
      quantity,
    })
    setItemSources((current) => ({
      ...current,
      [index]: [
        {
          inventory_source_id: String(source.id),
          code: source.code,
          remaining_length: source.remaining_length,
          // Bán nguyên cuộn (kg): luôn trọn remaining_length. Bán tôn đã cắt (mét): đồng bộ với "Số
          // lượng" nhân viên nhập (xem handleQuantityChange).
          quantity: isCut ? '' : source.remaining_length,
        },
      ],
    }))

    if (isCut) {
      fetchPricingInfo(index, String(product.id), customerId, true)
    } else {
      // Mục 4.2: bán nguyên cuộn theo kg không có giá đề xuất cố định, nhân viên luôn tự nhập giá/kg.
      setPricingInfo((current) => {
        const next = { ...current }
        delete next[index]
        return next
      })
    }
  }

  // Số lượng (mét) của dòng tôn đã cắt luôn đúng bằng số lượng tiêu thụ từ cuộn/lô duy nhất đã chọn —
  // phải đồng bộ lại mỗi khi nhân viên sửa số lượng (vì giờ luôn đúng 1 nguồn/dòng, mục 7.1).
  function handleQuantityChange(index: number, value: string) {
    updateItem(index, { quantity: value })
    if (isCutTonProduct(items[index].product_id) && itemSources[index]?.[0]) {
      setItemSources((current) => ({
        ...current,
        [index]: [{ ...current[index][0], quantity: value }],
      }))
    }
  }

  // Hiệu chỉnh #2 (mục 4): tôn đã cắt chỉ bán theo tấm nguyên — số mét nhập vào phải là bội số của
  // độ dài/tấm (`product.length`). Chỉ là cảnh báo phía FE, validate thật nằm ở backend.
  function cutTonLengthError(index: number): string | undefined {
    const product = products.find((p) => String(p.id) === items[index].product_id)
    if (!product || !isCutTonProduct(items[index].product_id)) return undefined
    const length = Number(product.length)
    const quantity = Number(items[index].quantity)
    if (!quantity || length <= 0) return undefined
    const remainder = quantity % length
    if (Math.min(remainder, length - remainder) > 0.001) {
      return `Chỉ bán theo tấm nguyên (mỗi tấm ${formatMoney(length)}m) — số mét phải là bội số của ${formatMoney(length)}m.`
    }
    return undefined
  }

  function shortageFor(index: number): number {
    const info = pricingInfo[index]
    if (!info?.availableQuantity) return 0
    const requested = Number(items[index].quantity) || 0
    const available = Number(info.availableQuantity)
    return Math.max(0, requested - available)
  }

  function itemError(index: number, field: keyof ItemFormState): string | undefined {
    return errors[`items.${index}.${field}`]?.[0]
  }

  function lineTotal(item: ItemFormState): number {
    return (Number(item.quantity) || 0) * (Number(item.selling_price) || 0) - (Number(item.discount) || 0)
  }

  const total = items.reduce((sum, item) => sum + lineTotal(item), 0)

  // Hiển thị thêm SĐT/địa chỉ của khách đang chọn để nhân viên tiện liên hệ/giao hàng, chỉ mang tính tham khảo.
  const selectedCustomer = customers.find((c) => String(c.id) === customerId)

  // Tiền thừa trả khách (dư) hoặc còn thiếu (đặt cọc/ghi nợ) — chỉ tính khi chọn "Thanh toán ngay".
  const amountPaidNumber = Number(amountPaid) || 0
  const paymentDifference = amountPaidNumber - total

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      customer_id: Number(customerId),
      notes: notes.trim() || null,
      items: items.map((item, index) => ({
        product_id: Number(item.product_id),
        unit_id: Number(item.unit_id),
        quantity: item.quantity,
        selling_price: item.selling_price,
        discount: item.discount || 0,
        ...(isTonProduct(item.product_id)
          ? {
              sources: (itemSources[index] ?? [])
                .filter((s) => s.inventory_source_id)
                .map((s) => ({
                  inventory_source_id: Number(s.inventory_source_id),
                  quantity: s.quantity,
                })),
            }
          : {}),
      })),
      ...(!isEditing && amountPaidNumber > 0
        ? {
            payment: {
              amount: amountPaidNumber,
              method: paymentMethod === 'cash' ? 'Tiền mặt' : 'Chuyển khoản',
            },
          }
        : {}),
      ...(!isEditing ? { deliver_later: deliverLater } : {}),
    }

    try {
      if (isEditing) {
        await api.patch(`/api/sales-orders/${id}`, { ...payload, reason: reason || null })
        toast.success('Đã cập nhật đơn bán hàng.')
      } else {
        const { data } = await api.post<SalesOrder>('/api/sales-orders', payload)
        if (amountPaidNumber > 0 && paymentDifference > 0) {
          toast.success(`Đã tạo đơn bán hàng. Trả lại khách: ${formatMoney(paymentDifference)}`)
        } else if (data.delivery_note) {
          toast.success(`Đã tạo đơn bán hàng và phiếu giao hàng ${data.delivery_note.code}.`)
        } else {
          toast.success('Đã tạo đơn bán hàng.')
        }
      }
      navigate('/sales-orders')
      // Lưu thành công: các lần "Cắt tôn" vừa tạo đã gắn đúng vào đơn, không cần rollback khi unmount.
      hasSubmittedRef.current = true
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
        toast.error('Dữ liệu chưa hợp lệ, vui lòng kiểm tra lại.')
      } else if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể lưu đơn bán hàng.')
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
          {isEditing ? 'Sửa đơn bán hàng' : 'Thêm đơn bán hàng'}
        </h1>
        {isEditing && (
          <Badge variant="outline" className={salesOrderStatusClassNames[status]}>
            {salesOrderStatusLabels[status]}
          </Badge>
        )}
      </div>

      {!isEditable && (
        <p className="text-sm text-muted-foreground">
          Đơn đã ở trạng thái "{salesOrderStatusLabels[status]}" nên không thể chỉnh sửa.
        </p>
      )}

      <form onSubmit={handleSubmit} className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        <aside className="rounded-xl border bg-card p-5 text-card-foreground shadow-sm lg:order-2 lg:sticky lg:top-4">
          <div className="mb-5">
            <h2 className="text-base font-semibold">Thông tin đơn hàng</h2>
            <p className="mt-1 text-sm text-muted-foreground">
              Thông tin khách hàng{!isEditing ? ' và thanh toán' : ''}
            </p>
          </div>
          <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="so-customer">Khách hàng</Label>
              <Select value={customerId} onValueChange={setCustomerId} disabled={!isEditable}>
                <SelectTrigger id="so-customer" className="w-full">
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
              {errors.customer_id && (
                <p className="text-sm text-destructive">{errors.customer_id[0]}</p>
              )}
              {selectedCustomer && (selectedCustomer.phone || selectedCustomer.address) && (
                <div className="flex flex-col gap-0.5 text-xs text-muted-foreground">
                  {selectedCustomer.phone && <span>SĐT: {selectedCustomer.phone}</span>}
                  {selectedCustomer.address && <span>Địa chỉ: {selectedCustomer.address}</span>}
                </div>
              )}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="so-notes">Ghi chú</Label>
              <Textarea
                id="so-notes"
                value={notes}
                disabled={!isEditable}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Ghi chú cho đơn hàng (hiển thị trên phiếu xuất hàng)"
              />
              {errors.notes && <p className="text-sm text-destructive">{errors.notes[0]}</p>}
            </div>
            {!isEditing && (
              <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={deliverLater} onCheckedChange={(checked) => setDeliverLater(checked === true)} />
                Giao hàng sau
              </label>
            )}
          </div>

          {!isEditing && (
            <div className="mt-6 border-t pt-5">
              <h3 className="text-sm font-semibold">Thanh toán</h3>
              <div className="mt-3 flex flex-col gap-3">
                <div className="flex flex-col gap-2">
                  <Label htmlFor="so-amount-paid">Khách trả</Label>
                  <Input
                    id="so-amount-paid"
                    type="text"
                    className="text-right"
                    placeholder="0"
                    value={formatMoney(Number(amountPaid))}
                    onChange={(e) => setAmountPaid(e.target.value.replace(/\s/g, ''))}
                  />
                  {errors['payment.amount'] && (
                    <p className="text-sm text-destructive">{errors['payment.amount'][0]}</p>
                  )}
                </div>

                {total > 0 && (
                  <p
                    className={cn(
                      'text-sm font-medium',
                      paymentDifference >= 0 ? 'text-success' : 'text-warning'
                    )}
                  >
                    {paymentDifference >= 0
                      ? `Đã thanh toán đủ.${paymentDifference > 0 ? ` (Thừa: ${formatMoney(paymentDifference)})` : ''}`
                      : `Còn thiếu: ${formatMoney(Math.abs(paymentDifference))}`}
                  </p>
                )}

                <div className="flex items-center gap-4">
                  <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                      checked={paymentMethod === 'cash'}
                      onCheckedChange={() => setPaymentMethod('cash')}
                    />
                    Tiền mặt
                  </label>
                  <label className="flex items-center gap-2 text-sm">
                    <Checkbox
                      checked={paymentMethod === 'transfer'}
                      onCheckedChange={() => setPaymentMethod('transfer')}
                    />
                    Chuyển khoản
                  </label>
                </div>
              </div>
            </div>
          )}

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
                onClick={() => navigate('/sales-orders')}
              >
                Hủy
              </Button>
              {isEditable && (
                <Button type="submit" className="flex-1" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang lưu...' : isEditing ? 'Lưu thay đổi' : 'Tạo đơn bán hàng'}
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
              <p className="mt-1 text-sm text-muted-foreground">Thông tin số lượng và giá bán</p>
            </div>
            {isEditable && (
              <div className="flex items-center gap-2">
                <Button type="button" variant="outline" size="sm" onClick={() => setCutDialogOpen(true)}>
                  <Scissors /> Cắt tôn
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={addItem}>
                  <Plus /> Thêm dòng
                </Button>
              </div>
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
                  <TableHead className="w-40 text-right">Giá bán</TableHead>
                  <TableHead className="w-32 text-right">Thành tiền</TableHead>
                  {isEditable && <TableHead className="w-16" />}
                </TableRow>
              </TableHeader>
              <TableBody>
                {items.map((item, index) => (
                  <Fragment key={index}>
                  <TableRow>
                    <TableCell>
                      <Select
                        value={productSelectValueFor(index)}
                        onValueChange={(value) => handleProductSelectChange(index, value)}
                        disabled={!isEditable}
                      >
                        <SelectTrigger className="w-full">
                          <SelectValue placeholder="Chọn sản phẩm" />
                        </SelectTrigger>
                        <SelectContent>
                          {products
                            .filter((p) => p.product_type !== 'ton')
                            .map((p) => (
                              <SelectItem key={`p-${p.id}`} value={`p-${p.id}`}>
                                {p.sku} — {p.name}
                              </SelectItem>
                            ))}
                          {tonSelectOptionsFor(index).map((o) => (
                            <SelectItem key={o.value} value={o.value}>
                              {o.label}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                      {itemError(index, 'product_id') && (
                        <p className="text-sm text-destructive">{itemError(index, 'product_id')}</p>
                      )}
                    </TableCell>
                    <TableCell>
                      {isTonProduct(item.product_id) ? (
                        // PHAN-TICH-NGHIEP-VU-BAN-TON-V2.md mục 3.2 — ẩn hẳn select Đơn vị cho dòng
                        // tôn, hệ thống tự suy ra ngầm theo đúng cuộn/lô đã chọn ở ô "Sản phẩm".
                        <span className="flex h-9 items-center text-sm text-muted-foreground">
                          {units.find((u) => String(u.id) === item.unit_id)?.symbol ?? '—'}
                        </span>
                      ) : (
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
                      )}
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
                        onChange={(e) => handleQuantityChange(index, e.target.value)}
                        disabled={!isEditable}
                      />
                      {itemError(index, 'quantity') && (
                        <p className="text-sm text-destructive">{itemError(index, 'quantity')}</p>
                      )}
                      {cutTonLengthError(index) && (
                        <p className="text-right text-sm text-destructive">{cutTonLengthError(index)}</p>
                      )}
                      {pricingInfo[index]?.availableQuantity && (
                        <p
                          className={cn(
                            'mt-1 text-right text-xs',
                            shortageFor(index) > 0 ? 'text-warning' : 'text-muted-foreground'
                          )}
                        >
                          Tồn: {formatMoney(Number(pricingInfo[index].availableQuantity))}
                          {shortageFor(index) > 0 && (
                            <> · Thiếu: {formatMoney(shortageFor(index))}</>
                          )}
                        </p>
                      )}
                    </TableCell>
                    <TableCell>
                      <Input
                        type="text"
                        className="text-right"
                        value={formatMoney(Number(item.selling_price))}
                        onChange={(e) => updateItem(index, { selling_price: e.target.value.replace(/\s/g, '') })}
                        disabled={!isEditable}
                      />
                      {itemError(index, 'selling_price') && (
                        <p className="text-sm text-destructive">
                          {itemError(index, 'selling_price')}
                        </p>
                      )}
                      {pricingInfo[index] && (
                        <div className="mt-1 flex flex-col items-end gap-0.5 text-xs text-muted-foreground">
                          {pricingInfo[index].suggestedPrice && (
                            <button
                              type="button"
                              className="underline decoration-dotted hover:text-foreground disabled:no-underline"
                              onClick={() =>
                                updateItem(index, { selling_price: pricingInfo[index].suggestedPrice! })
                              }
                              disabled={!isEditable}
                            >
                              Đề xuất: {formatMoney(Number(pricingInfo[index].suggestedPrice))}
                            </button>
                          )}
                          {pricingInfo[index].recentCustomerPrice && (
                            <button
                              type="button"
                              className="underline decoration-dotted hover:text-foreground disabled:no-underline"
                              onClick={() =>
                                updateItem(index, {
                                  selling_price: pricingInfo[index].recentCustomerPrice!,
                                })
                              }
                              disabled={!isEditable}
                            >
                              Giá gần nhất KH: {formatMoney(Number(pricingInfo[index].recentCustomerPrice))}
                            </button>
                          )}
                        </div>
                      )}
                    </TableCell>
                    <TableCell className="text-right">{formatMoney(lineTotal(item))}</TableCell>
                    {isEditable && (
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
                    )}
                  </TableRow>
                  {isTonProduct(item.product_id) && itemSources[index]?.[0] && (
                    <TableRow>
                      <TableCell colSpan={isEditable ? 6 : 5} className="bg-muted/30 py-1">
                        {isCutTonProduct(item.product_id) ? (
                          // Mục 4 — tôn đã cắt: nhập mét như bình thường, bắt buộc bội số của độ dài/tấm.
                          <p className="text-xs text-muted-foreground">
                            Lô đã cắt <span className="font-medium">{itemSources[index][0].code}</span> — còn{' '}
                            {formatMoney(Number(itemSources[index][0].remaining_length))}m.
                            {Number(item.quantity) > 0 && (
                              <>
                                {' '}
                                = {formatMoney(
                                  Number(item.quantity) /
                                    Number(products.find((p) => String(p.id) === item.product_id)?.length || 1)
                                )}{' '}
                                tấm.
                              </>
                            )}
                          </p>
                        ) : (
                          // Mục 3.2 — cuộn chưa cắt: luôn bán trọn, nhân viên tự nhập giá/kg.
                          <p className="text-xs text-muted-foreground">
                            Bán trọn cuộn <span className="font-medium">{itemSources[index][0].code}</span> —{' '}
                            {formatMoney(Number(itemSources[index][0].remaining_length))}m, tự điền{' '}
                            {formatMoney(Number(item.quantity) || 0)}kg (ước tính). Giá bán/kg nhân viên tự nhập.
                          </p>
                        )}
                      </TableCell>
                    </TableRow>
                  )}
                  </Fragment>
                ))}
              </TableBody>
            </Table>
          </div>
          </section>

        {isEditing && isEditable && (
          <div className="flex flex-col gap-2 rounded-xl border bg-card p-5 text-card-foreground shadow-sm">
            <Label htmlFor="so-reason">Lý do thay đổi (tùy chọn)</Label>
            <Textarea
              id="so-reason"
              placeholder="Ví dụ: Khách thương lượng lại giá..."
              value={reason}
              onChange={(e) => setReason(e.target.value)}
            />
          </div>
        )}
        </div>
      </form>

      <TonCutDialog open={cutDialogOpen} onOpenChange={setCutDialogOpen} onSaved={handleCutSaved} />
    </div>
  )
}
