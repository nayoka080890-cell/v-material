import { Link } from 'react-router-dom'
import { BarChart3, FileClock, History, Package, ReceiptText, Truck, Undo2, Users } from 'lucide-react'

// Task 24 — Final Review: trang tổng hợp các báo cáo trong overview §55. Phần lớn đã có màn hình riêng từ
// các task trước (tồn kho, lịch sử nhập hàng, công nợ, giao hàng, trả hàng...) — trang này chỉ gom lại thành
// 1 nơi để dễ điều hướng, cộng với 2 báo cáo mới của Task 24 (doanh thu, nhập/xuất/chuyển/điều chỉnh, audit log).
const reportLinks: { to: string; label: string; description: string; icon: typeof BarChart3 }[] = [
  {
    to: '/reports/revenue',
    label: 'Doanh thu & lợi nhuận gộp',
    description: 'Doanh thu, giá vốn và lợi nhuận gộp theo phiếu giao hàng đã xác nhận.',
    icon: BarChart3,
  },
  {
    to: '/reports/inventory-movements',
    label: 'Nhập / Xuất / Chuyển / Điều chỉnh',
    description: 'Lịch sử mọi giao dịch làm thay đổi tồn kho.',
    icon: History,
  },
  {
    to: '/inventory',
    label: 'Tồn kho hiện tại',
    description: 'Tồn kho theo sản phẩm/kho, giá nhập tham khảo và giá bán hiện tại.',
    icon: Package,
  },
  {
    to: '/purchase-receivings',
    label: 'Lịch sử nhập hàng',
    description: 'Danh sách phiếu nhập, lọc theo thời gian/nhà cung cấp/trạng thái thanh toán.',
    icon: Truck,
  },
  {
    to: '/delivery-notes',
    label: 'Giao hàng',
    description: 'Danh sách phiếu giao hàng và trạng thái.',
    icon: ReceiptText,
  },
  {
    to: '/customer-returns',
    label: 'Trả hàng',
    description: 'Danh sách hàng khách trả lại.',
    icon: Undo2,
  },
  {
    to: '/customer-payments',
    label: 'Công nợ khách hàng',
    description: 'Tổng phải thu, đã thanh toán, còn phải thu theo khách hàng.',
    icon: Users,
  },
  {
    to: '/supplier-payments',
    label: 'Công nợ nhà cung cấp',
    description: 'Tổng phải trả, đã trả trước, còn phải trả, hạn thanh toán tiếp theo.',
    icon: Users,
  },
  {
    to: '/reports/audit-log',
    label: 'Audit log',
    description: 'Lịch sử thay đổi quan trọng — ai, làm gì, khi nào, trước/sau, vì sao.',
    icon: FileClock,
  },
]

export function ReportsPage() {
  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Báo cáo</h1>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {reportLinks.map(({ to, label, description, icon: Icon }) => (
          <Link
            key={to}
            to={to}
            className="flex flex-col gap-2 border p-4 transition-colors hover:bg-accent hover:text-accent-foreground"
          >
            <Icon className="size-5" />
            <span className="font-medium">{label}</span>
            <span className="text-sm text-muted-foreground">{description}</span>
          </Link>
        ))}
      </div>
    </div>
  )
}
