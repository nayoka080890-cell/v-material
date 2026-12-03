import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { isAxiosError } from 'axios'
import { Ban, Pencil, Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import type { TonProcessing } from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Badge } from '@/components/ui/badge'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { TonCutDialog } from '@/components/TonCutDialog'

import { formatMoney } from '@/utils/format'

// tasks_addition/phase07/task_27.md — Hủy 1 lần gia công, có nhập lý do, xác nhận trước khi thực hiện
// (Rule 14.1 ui-ux-rules.md: hành động nguy hiểm cần xác nhận).
function CancelProcessingDialog({
  processing,
  onOpenChange,
  onCancelled,
}: {
  processing: TonProcessing | null
  onOpenChange: (open: boolean) => void
  onCancelled: () => Promise<void>
}) {
  const [reason, setReason] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (!processing) setReason('')
  }, [processing])

  async function handleConfirm() {
    if (!processing) return
    setIsSubmitting(true)
    try {
      await api.post(`/api/ton-processings/${processing.id}/cancel`, { reason: reason || null })
      toast.success('Đã hủy gia công.')
      onOpenChange(false)
      await onCancelled()
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        toast.error(err.response.data?.errors?.id?.[0] ?? 'Không thể hủy lần gia công này.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={!!processing} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Hủy gia công "{processing?.code}"?</DialogTitle>
        </DialogHeader>
        <p className="text-sm text-muted-foreground">
          Cuộn nguồn sẽ được hoàn trả đúng số mét đã tiêu hao; sản phẩm đầu ra tương ứng sẽ không còn
          sử dụng được. Hành động này không thể hoàn tác.
        </p>
        <div className="flex flex-col gap-2">
          <Label htmlFor="cancel-reason">Lý do hủy</Label>
          <Textarea id="cancel-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Đóng
          </Button>
          <Button
            type="button"
            variant="destructive"
            disabled={isSubmitting}
            onClick={handleConfirm}
          >
            {isSubmitting ? 'Đang hủy...' : 'Xác nhận hủy'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

export function TonProcessingsPage() {
  const [processings, setProcessings] = useState<TonProcessing[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<TonProcessing | null>(null)
  const [cancelling, setCancelling] = useState<TonProcessing | null>(null)

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  async function loadProcessings() {
    setIsLoading(true)
    try {
      const { data } = await api.get<TonProcessing[]>('/api/ton-processings', {
        params: { ...(debouncedSearch ? { search: debouncedSearch } : {}) },
      })
      setProcessings(data)
    } catch {
      toast.error('Không thể tải lịch sử gia công.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadProcessings()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch])

  function openCreateDialog() {
    setEditing(null)
    setDialogOpen(true)
  }

  function openEditDialog(processing: TonProcessing) {
    setEditing(processing)
    setDialogOpen(true)
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Gia công tôn</h1>
        <Button size="sm" onClick={openCreateDialog}>
          <Plus /> Cắt tôn
        </Button>
      </div>

      <div className="relative max-w-xs">
        <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          placeholder="Tìm theo mã gia công..."
          className="pl-8"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
        />
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Mã gia công</TableHead>
              <TableHead>Cuộn nguồn</TableHead>
              <TableHead>Sản phẩm đầu ra</TableHead>
              <TableHead className="text-right">Số tấm</TableHead>
              <TableHead className="text-right">Tổng mét</TableHead>
              <TableHead>Cuộn mới</TableHead>
              <TableHead>Ngày gia công</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && processings.length === 0 && (
              <TableRow>
                <TableCell colSpan={9} className="text-center text-muted-foreground">
                  {debouncedSearch ? 'Không tìm thấy gia công phù hợp.' : 'Chưa có gia công nào.'}
                </TableCell>
              </TableRow>
            )}
            {processings.map((p) => (
              <TableRow key={p.id} className={p.status === 'cancelled' ? 'opacity-60' : undefined}>
                <TableCell className="font-mono text-xs">{p.code}</TableCell>
                <TableCell className="font-mono text-xs">{p.source_inventory_source?.code ?? '—'}</TableCell>
                <TableCell>
                  {p.output_product?.sku} — {p.output_product?.name}
                </TableCell>
                <TableCell className="text-right">{p.sheet_count ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(p.quantity_produced)}m</TableCell>
                <TableCell className="font-mono text-xs">{p.output_inventory_source?.code ?? '—'}</TableCell>
                <TableCell>{p.processed_date}</TableCell>
                <TableCell className="text-center">
                  {p.status === 'cancelled' ? (
                    <Badge variant="outline" className="border-neutral text-neutral">
                      Đã hủy
                    </Badge>
                  ) : (
                    <Badge variant="outline" className="border-success text-success">
                      Hoạt động
                    </Badge>
                  )}
                </TableCell>
                <TableCell className="flex justify-end gap-2">
                  {p.status !== 'cancelled' && (
                    <>
                      <Button
                        variant="outline"
                        size="icon-sm"
                        className="text-info hover:text-info-dark"
                        onClick={() => openEditDialog(p)}
                      >
                        <Pencil />
                      </Button>
                      <Button
                        variant="outline"
                        size="icon-sm"
                        className="text-destructive hover:text-destructive-dark"
                        onClick={() => setCancelling(p)}
                      >
                        <Ban />
                      </Button>
                    </>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <TonCutDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        editing={editing}
        onSaved={loadProcessings}
      />

      <CancelProcessingDialog
        processing={cancelling}
        onOpenChange={(open) => !open && setCancelling(null)}
        onCancelled={loadProcessings}
      />
    </div>
  )
}
