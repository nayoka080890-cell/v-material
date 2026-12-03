import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Search } from 'lucide-react'
import api from '@/lib/api'
import type { AuditLogEntry } from '@/lib/master-data-types'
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

const actionLabels: Record<string, string> = {
  updated: 'Sửa',
  cancelled: 'Hủy',
  confirmed: 'Xác nhận',
  adjusted: 'Điều chỉnh tồn kho',
}

function formatDateTime(value: string) {
  return new Date(value).toLocaleString('vi-VN')
}

function formatValues(values: Record<string, unknown> | null): string {
  if (!values) return '—'
  return JSON.stringify(values)
}

export function AuditLogPage() {
  const [entries, setEntries] = useState<AuditLogEntry[]>([])
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')
  const [isLoading, setIsLoading] = useState(true)

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  async function loadEntries() {
    setIsLoading(true)
    try {
      const { data } = await api.get<AuditLogEntry[]>('/api/reports/audit-log', {
        params: {
          ...(debouncedSearch ? { search: debouncedSearch } : {}),
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      })
      setEntries(data)
    } catch {
      toast.error('Không thể tải audit log.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadEntries()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, dateFrom, dateTo])

  return (
    <div className="flex flex-col gap-4">
      <h1 className="text-page-title font-semibold">Audit log</h1>
      <p className="text-sm text-muted-foreground">
        Lịch sử các thay đổi quan trọng: ai thực hiện, làm gì, khi nào, trước/sau khi thay đổi, và vì sao.
      </p>

      <div className="flex flex-wrap items-end gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã (SO-, PO-, ADJ-...)..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <div className="flex flex-col gap-2">
          <Label htmlFor="audit-from">Từ ngày</Label>
          <Input id="audit-from" type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
        </div>
        <div className="flex flex-col gap-2">
          <Label htmlFor="audit-to">Đến ngày</Label>
          <Input id="audit-to" type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
        </div>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Thời gian</TableHead>
              <TableHead>Mã</TableHead>
              <TableHead>Hành động</TableHead>
              <TableHead>Người thực hiện</TableHead>
              <TableHead>Trước</TableHead>
              <TableHead>Sau</TableHead>
              <TableHead>Lý do</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && entries.length === 0 && (
              <TableRow>
                <TableCell colSpan={7} className="text-center text-muted-foreground">
                  Chưa có thay đổi nào được ghi nhận.
                </TableCell>
              </TableRow>
            )}
            {entries.map((entry) => (
              <TableRow key={entry.id}>
                <TableCell className="text-xs">{formatDateTime(entry.created_at)}</TableCell>
                <TableCell className="font-mono text-xs">{entry.reference_code}</TableCell>
                <TableCell>{actionLabels[entry.action] ?? entry.action}</TableCell>
                <TableCell>{entry.user?.name ?? '—'}</TableCell>
                <TableCell className="max-w-xs truncate text-xs text-muted-foreground" title={formatValues(entry.old_values)}>
                  {formatValues(entry.old_values)}
                </TableCell>
                <TableCell className="max-w-xs truncate text-xs text-muted-foreground" title={formatValues(entry.new_values)}>
                  {formatValues(entry.new_values)}
                </TableCell>
                <TableCell className="text-muted-foreground">{entry.reason ?? '—'}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
