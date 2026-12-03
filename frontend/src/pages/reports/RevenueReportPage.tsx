import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import api from '@/lib/api'
import type { RevenueReport } from '@/lib/master-data-types'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

import { formatMoney } from '@/utils/format'

export function RevenueReportPage() {
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [report, setReport] = useState<RevenueReport | null>(null)
  const [isLoading, setIsLoading] = useState(true)

  async function loadReport() {
    setIsLoading(true)
    try {
      const { data } = await api.get<RevenueReport>('/api/reports/revenue', {
        params: {
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      })
      setReport(data)
    } catch {
      toast.error('Không thể tải báo cáo doanh thu.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadReport()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dateFrom, dateTo])

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Doanh thu & lợi nhuận gộp</h1>
      <p className="text-sm text-muted-foreground">
        Chỉ tính các phiếu giao hàng đã xác nhận. Giá vốn = giá mua (BR-001), không gồm chi phí vận hành/gia công.
      </p>

      <div className="flex items-center gap-3">
        <div className="flex flex-col gap-2">
          <Label htmlFor="rev-from">Từ ngày</Label>
          <Input id="rev-from" type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
        </div>
        <div className="flex flex-col gap-2">
          <Label htmlFor="rev-to">Đến ngày</Label>
          <Input id="rev-to" type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
        </div>
      </div>

      {report && (
        <div className="grid grid-cols-3 gap-4 border p-4 text-sm">
          <div>
            <p className="text-muted-foreground">Doanh thu</p>
            <p className="text-base font-semibold">{formatMoney(report.total_revenue)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Giá vốn</p>
            <p className="text-base font-semibold">{formatMoney(report.total_cost)}</p>
          </div>
          <div>
            <p className="text-muted-foreground">Lợi nhuận gộp</p>
            <p className="text-base font-semibold">{formatMoney(report.gross_profit)}</p>
          </div>
        </div>
      )}

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Sản phẩm</TableHead>
              <TableHead className="text-right">Số lượng</TableHead>
              <TableHead className="text-right">Doanh thu</TableHead>
              <TableHead className="text-right">Giá vốn</TableHead>
              <TableHead className="text-right">Lợi nhuận gộp</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && (!report || report.by_product.length === 0) && (
              <TableRow>
                <TableCell colSpan={5} className="text-center text-muted-foreground">
                  Chưa có dữ liệu trong khoảng thời gian này.
                </TableCell>
              </TableRow>
            )}
            {report?.by_product.map((row) => (
              <TableRow key={row.product_id}>
                <TableCell>{row.product_name}</TableCell>
                <TableCell className="text-right">{formatMoney(row.quantity)}</TableCell>
                <TableCell className="text-right">{formatMoney(row.revenue)}</TableCell>
                <TableCell className="text-right">{formatMoney(row.cost)}</TableCell>
                <TableCell className="text-right">{formatMoney(row.gross_profit)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
