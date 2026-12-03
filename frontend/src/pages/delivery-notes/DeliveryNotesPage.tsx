import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Eye, Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import type { DeliveryNote, DeliveryNoteStatus } from '@/lib/master-data-types'
import { deliveryNoteStatusClassNames, deliveryNoteStatusLabels } from '@/lib/delivery-note-status'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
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

export function DeliveryNotesPage() {
  const navigate = useNavigate()
  const [deliveryNotes, setDeliveryNotes] = useState<DeliveryNote[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<DeliveryNoteStatus | 'all'>('all')

  async function loadDeliveryNotes(searchTerm: string, status: DeliveryNoteStatus | 'all') {
    setIsLoading(true)
    try {
      const { data } = await api.get<DeliveryNote[]>('/api/delivery-notes', {
        params: {
          ...(searchTerm ? { search: searchTerm } : {}),
          ...(status !== 'all' ? { status } : {}),
        },
      })
      setDeliveryNotes(data)
    } catch {
      toast.error('Không thể tải danh sách phiếu giao hàng.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    loadDeliveryNotes(debouncedSearch, statusFilter)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch, statusFilter])

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Phiếu giao hàng</h1>
        <Button size="sm" onClick={() => navigate('/delivery-notes/create')}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="flex items-center gap-3">
        <div className="relative max-w-xs flex-1">
          <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Tìm theo mã phiếu..."
            className="pl-8"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
        </div>
        <Select
          value={statusFilter}
          onValueChange={(value) => setStatusFilter(value as DeliveryNoteStatus | 'all')}
        >
          <SelectTrigger className="w-48">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Tất cả trạng thái</SelectItem>
            {Object.entries(deliveryNoteStatusLabels).map(([value, label]) => (
              <SelectItem key={value} value={value}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Kho giao</TableHead>
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Đơn bán hàng</TableHead>
              <TableHead>Khách hàng</TableHead>
              <TableHead>Ngày giao</TableHead>
              <TableHead className="text-right">Số dòng hàng</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && deliveryNotes.length === 0 && (
              <TableRow>
                <TableCell colSpan={8} className="text-center text-muted-foreground">
                  {debouncedSearch || statusFilter !== 'all'
                    ? 'Không tìm thấy phiếu giao hàng phù hợp.'
                    : 'Chưa có phiếu giao hàng nào.'}
                </TableCell>
              </TableRow>
            )}
            {deliveryNotes.map((dn) => (
              <TableRow key={dn.id}>
                <TableCell>{dn.warehouse?.name ?? '—'}</TableCell>
                <TableCell className="font-mono text-xs">{dn.code}</TableCell>
                <TableCell className="font-mono text-xs">{dn.sales_order?.code ?? '—'}</TableCell>
                <TableCell>{dn.customer?.name ?? '—'}</TableCell>
                <TableCell>{dn.delivered_date}</TableCell>
                <TableCell className="text-right">{dn.items_count ?? '—'}</TableCell>
                <TableCell className="text-center">
                  <Badge variant="outline" className={deliveryNoteStatusClassNames[dn.status]}>
                    {deliveryNoteStatusLabels[dn.status]}
                  </Badge>
                </TableCell>
                <TableCell className="text-right">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    title="Xem chi tiết"
                    onClick={() => navigate(`/delivery-notes/${dn.id}`)}
                  >
                    <Eye />
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>
    </div>
  )
}
