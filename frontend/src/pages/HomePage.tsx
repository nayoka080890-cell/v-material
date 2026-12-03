import { useEffect, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRight, BarChart3, Package, Plus, ShoppingCart, Truck, Users, Wallet } from 'lucide-react'
import api from '@/lib/api'
import { useAuth } from '@/lib/auth-context'
import type { PurchaseOrder } from '@/lib/master-data-types'
import { purchaseOrderStatusLabels } from '@/lib/purchase-order-status'
import { Button } from '@/components/ui/button'
import { formatMoney } from '@/utils/format'

interface RevenueData {
  period_start: string
  total_revenue: string
  daily: Record<string, string>
  customers: { id: number; name: string; revenue: string }[] | null
  products: { id: number; name: string; sku: string; revenue: string }[]
}

interface PurchaseData {
  count: number
  orders: PurchaseOrder[]
}

interface InventoryAlert {
  id: number
  name: string
  sku: string
  unit: string | null
  quantity: string | number
}

type DataState<T> =
  | { status: 'unavailable' | 'loading' | 'error'; data: null }
  | { status: 'ready'; data: T }

function useDashboardData<T>(path: string, enabled: boolean): DataState<T> {
  const [state, setState] = useState<DataState<T>>({ status: 'loading', data: null })

  useEffect(() => {
    if (!enabled) return
    let active = true
    api.get<T>(path)
      .then(({ data }) => {
        if (active) setState({ status: 'ready', data })
      })
      .catch(() => {
        if (active) setState({ status: 'error', data: null })
      })
    return () => { active = false }
  }, [path, enabled])

  return enabled ? state : { status: 'unavailable', data: null }
}

function StateMessage({ status }: { status: 'unavailable' | 'loading' | 'error' }) {
  if (status === 'unavailable') return <p className="text-sm text-muted-foreground">Không có quyền xem dữ liệu này.</p>
  if (status === 'error') return <p className="text-sm text-destructive">Không thể tải dữ liệu. Vui lòng tải lại trang.</p>
  return <p className="text-sm text-muted-foreground">Đang tải...</p>
}

function Metric<T>({ label, state, value, icon: Icon, detail }: {
  label: string
  state: DataState<T>
  value: (data: T) => string
  icon: typeof BarChart3
  detail: string
}) {
  return (
    <div className="border bg-card p-5">
      <div className="flex items-start justify-between gap-3">
        <p className="text-sm text-muted-foreground">{label}</p>
        <Icon className="size-5 shrink-0 text-primary" aria-hidden="true" />
      </div>
      <div className="mt-3">
        {state.status === 'ready'
          ? <p className="break-words text-2xl font-semibold tabular-nums">{value(state.data)}</p>
          : <StateMessage status={state.status} />}
      </div>
      <p className="mt-2 text-xs text-muted-foreground">{detail}</p>
    </div>
  )
}

function Panel({ title, description, to, children }: {
  title: string
  description: string
  to?: string
  children: ReactNode
}) {
  return (
    <section className="min-w-0 border bg-card p-5">
      <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-base font-semibold">{title}</h2>
          <p className="mt-1 text-sm text-muted-foreground">{description}</p>
        </div>
        {to && (
          <Link to={to} className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
            Xem tất cả <ArrowRight className="size-4" aria-hidden="true" />
          </Link>
        )}
      </div>
      {children}
    </section>
  )
}

function RevenueChart({ data }: { data: RevenueData }) {
  const [year, month] = data.period_start.split('-').map(Number)
  const days = new Date(year, month, 0).getDate()
  const values = Array.from({ length: days }, (_, index) => {
    const date = `${year}-${String(month).padStart(2, '0')}-${String(index + 1).padStart(2, '0')}`
    return { date, amount: Number(data.daily[date] ?? 0) }
  })
  const max = Math.max(0, ...values.map((item) => item.amount))

  return (
    <div>
      <p className="mb-3 text-xs text-muted-foreground">Doanh thu theo ngày (phiếu giao hàng đã xác nhận)</p>
      <div className="flex h-48 items-end gap-1 border-b" aria-label="Biểu đồ doanh thu theo ngày">
        {values.map(({ date, amount }, index) => (
          <div
            key={date}
            className="group flex h-full min-w-0 flex-1 items-end focus-visible:outline focus-visible:outline-primary"
            tabIndex={0}
            title={`${date}: ${formatMoney(amount)}`}
            aria-label={`Ngày ${index + 1}: ${formatMoney(amount)}`}
          >
            <div className="w-full bg-primary/70 group-hover:bg-primary group-focus:bg-primary" style={{ height: max > 0 ? `${(amount / max) * 100}%` : '0%' }} />
          </div>
        ))}
      </div>
      <div className="mt-2 flex justify-between text-xs text-muted-foreground">
        <span>01/{String(month).padStart(2, '0')}</span>
        <span>{days}/{String(month).padStart(2, '0')}</span>
      </div>
      {max === 0 && <p className="mt-3 text-sm text-muted-foreground">Chưa có doanh thu trong tháng này.</p>}
    </div>
  )
}

function Ranking({ rows }: { rows: { id: number; name: string; revenue: string; sku?: string }[] }) {
  if (rows.length === 0) return <p className="text-sm text-muted-foreground">Chưa có dữ liệu trong tháng này.</p>
  return (
    <ol className="divide-y">
      {rows.map((row, index) => (
        <li key={row.id} className="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
          <span className="flex size-8 shrink-0 items-center justify-center bg-muted text-sm font-medium">{index + 1}</span>
          <div className="min-w-0 flex-1">
            <p className="break-words text-sm font-medium">{row.name}</p>
            {row.sku && <p className="text-xs text-muted-foreground">{row.sku}</p>}
          </div>
          <span className="shrink-0 text-right text-sm font-semibold tabular-nums">{formatMoney(row.revenue)}</span>
        </li>
      ))}
    </ol>
  )
}

export function HomePage() {
  const { user } = useAuth()
  const permissions = user?.role?.permissions ?? []
  const can = (permission: string) => permissions.some((item) => item.name === permission)
  const revenue = useDashboardData<RevenueData>('/api/dashboard/revenue', can('view-reports'))
  const sales = useDashboardData<{ count: number }>('/api/dashboard/sales', can('manage-sales-orders'))
  const purchases = useDashboardData<PurchaseData>('/api/dashboard/purchases', can('manage-purchase-orders'))
  const inventory = useDashboardData<InventoryAlert[]>('/api/dashboard/inventory', can('view-inventory'))
  const receivables = useDashboardData<{ total: string }>('/api/dashboard/receivables', can('manage-customer-payments'))
  const payables = useDashboardData<{ total: string }>('/api/dashboard/payables', can('manage-supplier-payments'))
  const [apiStatus, setApiStatus] = useState<'checking' | 'online' | 'offline'>('checking')

  useEffect(() => {
    api.get('/up').then(() => setApiStatus('online')).catch(() => setApiStatus('offline'))
  }, [])

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-page-title font-semibold">Tổng quan</h1>
          <p className="mt-1 text-sm text-muted-foreground">Tình hình kinh doanh và công việc cần xử lý trong tháng</p>
        </div>
        {can('manage-sales-orders') && (
          <Button asChild><Link to="/sales-orders/create"><Plus /> Tạo đơn bán hàng</Link></Button>
        )}
      </div>

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <Metric label="Doanh thu tháng này" state={revenue} value={(data) => formatMoney(data.total_revenue)} icon={BarChart3} detail="Theo phiếu giao hàng đã xác nhận" />
        <Metric label="Đơn bán tháng này" state={sales} value={(data) => String(data.count)} icon={ShoppingCart} detail="Không tính đơn đã hủy" />
        <Metric label="Đơn mua tháng này" state={purchases} value={(data) => String(data.count)} icon={Truck} detail="Không tính đơn đã hủy" />
      </div>

      <Panel title="Doanh thu tháng này" description="Doanh thu ghi nhận theo ngày giao hàng" to={can('view-reports') ? '/reports/revenue' : undefined}>
        {revenue.status === 'ready' ? <RevenueChart data={revenue.data} /> : <StateMessage status={revenue.status} />}
      </Panel>

      <div className="grid gap-4 lg:grid-cols-2">
        <Panel title="Khách hàng hàng đầu" description="Top 5 theo doanh thu tháng này">
          {!can('manage-customers') ? <StateMessage status="unavailable" />
            : revenue.status === 'ready' ? (revenue.data.customers === null
              ? <StateMessage status="unavailable" />
              : <Ranking rows={revenue.data.customers} />)
              : <StateMessage status={revenue.status} />}
        </Panel>
        <Panel title="Sản phẩm bán chạy" description="Top 5 theo doanh thu tháng này" to={can('view-reports') ? '/reports/revenue' : undefined}>
          {revenue.status === 'ready' ? <Ranking rows={revenue.data.products} /> : <StateMessage status={revenue.status} />}
        </Panel>
        <Panel title="Đơn mua cần nhận hàng" description="5 đơn mới nhất chưa nhận đủ hàng" to={can('manage-purchase-orders') ? '/purchase-orders' : undefined}>
          {purchases.status !== 'ready' ? <StateMessage status={purchases.status} /> : purchases.data.orders.length === 0
            ? <p className="text-sm text-muted-foreground">Không có đơn hàng cần xử lý.</p>
            : <ul className="divide-y">{purchases.data.orders.map((order) => (
              <li key={order.id} className="flex flex-wrap items-center justify-between gap-2 py-3 first:pt-0 last:pb-0">
                <div>
                  <Link to={`/purchase-orders/${order.id}`} className="text-sm font-medium text-primary hover:underline">{order.code}</Link>
                  <p className="text-xs text-muted-foreground">{order.supplier?.name ?? '—'}</p>
                </div>
                <span className="text-sm text-muted-foreground">{purchaseOrderStatusLabels[order.status]}</span>
              </li>
            ))}</ul>}
        </Panel>
        <Panel title="Cảnh báo tồn kho" description="Sản phẩm hết hàng trên tất cả kho" to={can('view-inventory') ? '/inventory' : undefined}>
          {inventory.status !== 'ready' ? <StateMessage status={inventory.status} /> : inventory.data.length === 0
            ? <p className="text-sm text-muted-foreground">Không có sản phẩm hết hàng.</p>
            : <ul className="divide-y">{inventory.data.map((item) => (
              <li key={item.id} className="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                <Package className="size-5 shrink-0 text-warning" aria-hidden="true" />
                <div className="min-w-0 flex-1">
                  <p className="break-words text-sm font-medium">{item.name}</p>
                  <p className="text-xs text-muted-foreground">{item.sku}</p>
                </div>
                <span className="text-sm font-medium text-destructive">{formatMoney(item.quantity)} {item.unit}</span>
              </li>
            ))}</ul>}
        </Panel>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        {can('manage-customer-payments')
          ? <Link to="/customer-payments"><Metric label="Khách hàng còn phải thu" state={receivables} value={(data) => formatMoney(data.total)} icon={Users} detail="Công nợ hiện tại" /></Link>
          : <Metric label="Khách hàng còn phải thu" state={receivables} value={(data) => formatMoney(data.total)} icon={Users} detail="Công nợ hiện tại" />}
        {can('manage-supplier-payments')
          ? <Link to="/supplier-payments"><Metric label="Nhà cung cấp còn phải trả" state={payables} value={(data) => formatMoney(data.total)} icon={Wallet} detail="Công nợ hiện tại" /></Link>
          : <Metric label="Nhà cung cấp còn phải trả" state={payables} value={(data) => formatMoney(data.total)} icon={Wallet} detail="Công nợ hiện tại" />}
      </div>
      <p className="text-xs text-muted-foreground">
        Backend: {apiStatus === 'checking' ? 'Đang kiểm tra...' : apiStatus === 'online' ? 'Hoạt động' : 'Không kết nối được'}
      </p>
    </div>
  )
}
