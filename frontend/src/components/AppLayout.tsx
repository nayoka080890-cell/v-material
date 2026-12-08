import { ChevronDown, LogOut } from 'lucide-react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { useAuth } from '@/lib/auth-context'

type NavEntry =
  | { type: 'link'; to: string; label: string; end?: boolean }
  | { type: 'group'; label: string; items: { to: string; label: string }[] }

// Grouped by module so new phases (purchasing, inventory, sales...) each add one dropdown
// instead of widening the header row indefinitely (no sidebar allowed — Rule 1.3).
const navItems: NavEntry[] = [
  { type: 'link', to: '/', label: 'Trang chủ', end: true },
  {
    type: 'group',
    label: 'Sản phẩm',
    items: [
      { to: '/products', label: 'Danh sách sản phẩm' },
      { to: '/categories', label: 'Danh mục' },
      { to: '/units', label: 'Đơn vị tính' },
    ],
  },
  {
    type: 'group',
    label: 'Đối tác',
    items: [
      { to: '/customers', label: 'Khách hàng' },
      { to: '/suppliers', label: 'Nhà cung cấp' },
    ],
  },
  {
    type: 'group',
    label: 'Kho hàng',
    items: [
      { to: '/warehouses', label: 'Danh sách kho' },
      { to: '/inventory', label: 'Kiểm tra tồn kho' },
      { to: '/warehouse-transfers', label: 'Chuyển kho' },
      { to: '/inventory-adjustments', label: 'Điều chỉnh tồn kho' },
      { to: '/ton-processings', label: 'Gia công tôn' },
      { to: '/ton-profiles', label: 'Loại sóng (Tôn)' },
    ],
  },
  {
    type: 'group',
    label: 'Mua hàng',
    items: [
      { to: '/purchase-orders', label: 'Đơn đặt hàng' },
      { to: '/purchase-receivings', label: 'Lịch sử nhập hàng' },
      { to: '/supplier-payments', label: 'Thanh toán nhà cung cấp' },
    ],
  },
  {
    type: 'group',
    label: 'Bán hàng',
    items: [
      { to: '/sales-orders', label: 'Đơn bán hàng' },
      { to: '/delivery-notes', label: 'Phiếu giao hàng' },
      { to: '/customer-payments', label: 'Thanh toán khách hàng' },
      { to: '/customer-returns', label: 'Trả hàng khách' },
    ],
  },
  {
    type: 'group',
    label: 'Báo cáo',
    items: [
      { to: '/reports', label: 'Tổng hợp báo cáo' },
      { to: '/reports/revenue', label: 'Doanh thu & lợi nhuận gộp' },
      { to: '/reports/inventory-movements', label: 'Nhập/Xuất/Chuyển/Điều chỉnh' },
      { to: '/reports/audit-log', label: 'Audit log' },
    ],
  },
]

const navLinkClassName =
  'px-3 py-1.5 text-sm font-medium transition-colors hover:bg-accent hover:text-accent-foreground'

export function AppLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()

  async function handleLogout() {
    try {
      await logout()
      navigate('/login', { replace: true })
    } catch (err) {
      if (!isAxiosError(err) || err.response?.status !== 401) {
        toast.error('Đăng xuất thất bại. Vui lòng thử lại.')
      }
    }
  }

  return (
    <div className="flex min-h-svh flex-col">
      <header className="flex h-14 shrink-0 items-center gap-6 border-b px-6 print:hidden">
        <span className="shrink-0 text-base font-semibold">V-Material</span>
        <nav className="flex items-center gap-1">
          {navItems.map((item) => {
            if (item.type === 'link') {
              return (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.end}
                  className={({ isActive }) =>
                    cn(
                      navLinkClassName,
                      isActive ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'
                    )
                  }
                >
                  {item.label}
                </NavLink>
              )
            }

            const isGroupActive = item.items.some((sub) => location.pathname.startsWith(sub.to))

            return (
              <DropdownMenu key={item.label}>
                <DropdownMenuTrigger asChild>
                  <button
                    type="button"
                    className={cn(
                      navLinkClassName,
                      'inline-flex items-center gap-1',
                      isGroupActive ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'
                    )}
                  >
                    {item.label}
                    <ChevronDown className="size-3.5" />
                  </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                  {item.items.map((sub) => (
                    <DropdownMenuItem key={sub.to} asChild>
                      <NavLink to={sub.to}>{sub.label}</NavLink>
                    </DropdownMenuItem>
                  ))}
                </DropdownMenuContent>
              </DropdownMenu>
            )
          })}
        </nav>
        {user && (
          <div className="ml-auto flex shrink-0 items-center gap-3">
            <span className="text-sm text-muted-foreground">{user.name}</span>
            <Button
              variant="outline"
              size="icon-sm"
              className="text-destructive hover:text-destructive-dark"
              title="Đăng xuất"
              aria-label="Đăng xuất"
              onClick={handleLogout}
            >
              <LogOut />
            </Button>
          </div>
        )}
      </header>
      <main className="flex-1 p-6 print:p-0">
        <Outlet />
      </main>
    </div>
  )
}
