import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { ArrowLeft, Printer } from 'lucide-react'
import api from '@/lib/api'
import type { SalesOrderIssueInfo, SalesOrderItem } from '@/lib/master-data-types'
import { companyInfo } from '@/lib/company-info'
import { Button } from '@/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { formatMoney } from '@/utils/format'

function formatDate(value?: string) {
  if (!value) return '—'
  return new Date(value).toLocaleDateString('vi-VN')
}

function lineTotal(item: SalesOrderItem): number {
  return Number(item.quantity) * Number(item.selling_price) - Number(item.discount || 0)
}

export function SalesOrderIssuePage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [info, setInfo] = useState<SalesOrderIssueInfo | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  function load() {
    setIsLoading(true)
    api
      .get<SalesOrderIssueInfo>(`/api/sales-orders/${id}/issue-info`)
      .then(({ data }) => setInfo(data))
      .catch(() => toast.error('Không thể tải phiếu xuất hàng.'))
      .finally(() => setIsLoading(false))
  }

  useEffect(() => {
    load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  if (isLoading) {
    return <p className="text-muted-foreground">Đang tải...</p>
  }

  if (!info) {
    return <p className="text-muted-foreground">Không tìm thấy đơn bán hàng.</p>
  }

  const salesOrder = info.sales_order
  const items = salesOrder.items ?? []

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between print:hidden">
        <Button variant="outline" onClick={() => navigate('/sales-orders')}>
          <ArrowLeft /> Quay lại
        </Button>
        <Button onClick={() => window.print()}>
          <Printer /> In phiếu
        </Button>
      </div>

      <div className="mx-auto w-full max-w-4xl border bg-card p-8 text-sm text-card-foreground print:max-w-none print:border-0 print:p-0">
        <div className="flex items-start justify-between gap-6">
          <div className="flex flex-col gap-0.5">
            <p className="text-base font-bold">{companyInfo.name}</p>
            <p>SĐT: {companyInfo.phone}</p>
            <p>Email: {companyInfo.email}</p>
            <p>Địa chỉ: {companyInfo.address}</p>
            {companyInfo.description && <p>{companyInfo.description}</p>}
          </div>
          <div className="shrink-0 text-right">
            <p className="font-semibold">Số đơn: {salesOrder.code}</p>
            <p>Ngày: {formatDate(salesOrder.created_at)}</p>
          </div>
        </div>

        <h1 className="mt-6 text-center text-xl font-bold uppercase">Hóa đơn bán</h1>

        <div className="mt-6 grid grid-cols-2 gap-x-6 gap-y-1">
          <p>
            <span className="text-muted-foreground">Khách hàng: </span>
            {salesOrder.customer?.name ?? '—'}
          </p>
          <p>
            <span className="text-muted-foreground">Điện thoại: </span>
            {salesOrder.customer?.phone ?? ''}
          </p>
          <p className="col-span-2">
            <span className="text-muted-foreground">Địa chỉ: </span>
            {salesOrder.customer?.address ?? ''}
          </p>
          <p className="col-span-2">
              <span className="text-muted-foreground">Ghi chú: </span>
              {salesOrder.notes ??''}
            </p>
        </div>

        <div className="mt-6 overflow-hidden border">
          {/* table-fixed + explicit column widths keep the table within the page width — name/specification
              wrap onto multiple lines instead of overflowing and triggering a horizontal scrollbar. */}
          <Table className="table-fixed">
            <TableHeader>
              <TableRow>
                <TableHead className="w-[6%] text-center">STT</TableHead>
                <TableHead className="w-[28%]">Tên hàng</TableHead>
                <TableHead className="w-[20%]">Quy cách</TableHead>
                <TableHead className="w-[10%] text-right">Số lượng</TableHead>
                <TableHead className="w-[8%]">ĐVT</TableHead>
                <TableHead className="w-[14%] text-right">Đơn giá</TableHead>
                <TableHead className="w-[14%] text-right">Thành tiền</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {items.length === 0 && (
                <TableRow>
                  <TableCell colSpan={7} className="text-center text-muted-foreground">
                    Đơn hàng chưa có sản phẩm.
                  </TableCell>
                </TableRow>
              )}
              {items.map((item, index) => (
                <TableRow key={item.id}>
                  <TableCell className="text-center align-top">{index + 1}</TableCell>
                  <TableCell className="align-top break-words whitespace-normal">
                    {item.product?.name ?? '—'}
                  </TableCell>
                  <TableCell className="align-top break-words whitespace-normal">
                    {item.product?.specification ?? '—'}
                  </TableCell>
                  <TableCell className="align-top text-right">{formatMoney(item.quantity)}</TableCell>
                  <TableCell className="align-top">{item.unit?.symbol ?? '—'}</TableCell>
                  <TableCell className="align-top text-right">{formatMoney(item.selling_price)}</TableCell>
                  <TableCell className="align-top text-right">{formatMoney(lineTotal(item))}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>

        <div className="mt-4 ml-auto flex w-full max-w-sm flex-col gap-1">
          <div className="flex justify-between">
            <span>Tiền hàng đơn này</span>
            <span>{formatMoney(info.order_total)}</span>
          </div>
          <div className="flex justify-between">
            <span>Nợ cũ</span>
            <span>{formatMoney(info.previous_debt)}</span>
          </div>
          <div className="flex justify-between border-t pt-1 font-semibold">
            <span>Tổng cộng</span>
            <span>{formatMoney(info.grand_total)}</span>
          </div>
          <div className="flex justify-between">
            <span>Khách đã thanh toán</span>
            <span>{formatMoney(info.paid_amount)}</span>
          </div>
          <div className="flex justify-between border-t pt-1 font-semibold">
            <span>Còn lại</span>
            <span>{formatMoney(info.remaining_balance)}</span>
          </div>
        </div>

        <div className="mt-16 grid grid-cols-2 gap-6 text-center">
          <div>
            <p className="font-semibold">Người bán</p>
            <p className="mt-16 text-xs text-muted-foreground">(Ký, ghi rõ họ tên)</p>
          </div>
          <div>
            <p className="font-semibold">Người nhận hàng</p>
            <p className="mt-16 text-xs text-muted-foreground">(Ký, ghi rõ họ tên)</p>
          </div>
        </div>
      </div>
    </div>
  )
}
