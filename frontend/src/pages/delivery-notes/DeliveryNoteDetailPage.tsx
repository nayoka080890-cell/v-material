import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { CheckCircle2, XCircle } from 'lucide-react'
import api from '@/lib/api'
import type { DeliveryNote } from '@/lib/master-data-types'
import { deliveryNoteStatusClassNames, deliveryNoteStatusLabels } from '@/lib/delivery-note-status'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

import { formatMoney } from '@/utils/format'

export function DeliveryNoteDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [deliveryNote, setDeliveryNote] = useState<DeliveryNote | null>(null)
  const [isLoading, setIsLoading] = useState(true)
  const [isConfirming, setIsConfirming] = useState(false)
  const [showCancelDialog, setShowCancelDialog] = useState(false)
  const [cancelReason, setCancelReason] = useState('')

  function load() {
    setIsLoading(true)
    api
      .get<DeliveryNote>(`/api/delivery-notes/${id}`)
      .then(({ data }) => setDeliveryNote(data))
      .catch(() => toast.error('Không thể tải phiếu giao hàng.'))
      .finally(() => setIsLoading(false))
  }

  useEffect(() => {
    load()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  async function handleConfirm() {
    setIsConfirming(true)
    try {
      await api.patch(`/api/delivery-notes/${id}/confirm`)
      toast.success('Đã xác nhận giao hàng — tồn kho đã được cập nhật.')
      load()
    } catch (err) {
      if (isAxiosError(err) && (err.response?.status === 409 || err.response?.status === 422)) {
        const errors = (err.response.data?.errors ?? {}) as Record<string, string[]>
        const firstFieldError = Object.values(errors)[0]?.[0]
        const message = err.response.data?.message ?? firstFieldError ?? 'Không thể xác nhận phiếu giao hàng.'
        toast.error(message)
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsConfirming(false)
    }
  }

  async function handleCancel() {
    try {
      await api.patch(`/api/delivery-notes/${id}/cancel`, { reason: cancelReason || null })
      toast.success('Đã hủy phiếu giao hàng.')
      setShowCancelDialog(false)
      setCancelReason('')
      load()
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể hủy phiếu giao hàng.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
      setShowCancelDialog(false)
      setCancelReason('')
    }
  }

  if (isLoading) {
    return <p className="text-muted-foreground">Đang tải...</p>
  }

  if (!deliveryNote) {
    return <p className="text-muted-foreground">Không tìm thấy phiếu giao hàng.</p>
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Phiếu giao hàng {deliveryNote.code}</h1>
        <Badge variant="outline" className={deliveryNoteStatusClassNames[deliveryNote.status]}>
          {deliveryNoteStatusLabels[deliveryNote.status]}
        </Badge>
      </div>

      <div className="grid grid-cols-4 gap-4 text-sm">
        <div>
          <p className="text-muted-foreground">Đơn bán hàng</p>
          <p className="font-mono">{deliveryNote.sales_order?.code ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Khách hàng</p>
          <p>{deliveryNote.customer?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Kho giao</p>
          <p>{deliveryNote.warehouse?.name ?? '—'}</p>
        </div>
        <div>
          <p className="text-muted-foreground">Ngày giao</p>
          <p>{deliveryNote.delivered_date}</p>
        </div>
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Sản phẩm</TableHead>
              <TableHead>Đơn vị</TableHead>
              <TableHead className="text-right">Số lượng giao</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {(deliveryNote.items ?? []).map((item) => (
              <TableRow key={item.id}>
                <TableCell>
                  {item.product?.sku} — {item.product?.name}
                  {item.sources && item.sources.length > 0 && (
                    <p className="mt-1 text-xs text-muted-foreground">
                      Nguồn:{' '}
                      {item.sources
                        .map((s) => `${s.inventory_source?.code ?? '—'} (${formatMoney(s.quantity)})`)
                        .join(', ')}
                    </p>
                  )}
                </TableCell>
                <TableCell>{item.unit?.symbol ?? '—'}</TableCell>
                <TableCell className="text-right">{formatMoney(item.quantity)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      {deliveryNote.notes && (
        <p className="text-sm text-muted-foreground">Ghi chú: {deliveryNote.notes}</p>
      )}

      <div className="flex justify-end gap-2">
        <Button variant="outline" onClick={() => navigate('/delivery-notes')}>
          Quay lại danh sách
        </Button>
        {deliveryNote.status === 'pending' && (
          <>
            <Button
              variant="outline"
              className="text-destructive hover:text-destructive-dark"
              onClick={() => setShowCancelDialog(true)}
            >
              <XCircle /> Hủy phiếu
            </Button>
            <Button onClick={handleConfirm} disabled={isConfirming}>
              <CheckCircle2 /> {isConfirming ? 'Đang xác nhận...' : 'Xác nhận giao hàng'}
            </Button>
          </>
        )}
      </div>

      <AlertDialog
        open={showCancelDialog}
        onOpenChange={(open) => {
          setShowCancelDialog(open)
          if (!open) setCancelReason('')
        }}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Hủy phiếu giao hàng "{deliveryNote.code}"?</AlertDialogTitle>
            <AlertDialogDescription>Hành động này không thể hoàn tác.</AlertDialogDescription>
          </AlertDialogHeader>
          <div className="flex flex-col gap-2">
            <Label htmlFor="dn-cancel-reason">Lý do hủy (tùy chọn)</Label>
            <Textarea
              id="dn-cancel-reason"
              value={cancelReason}
              onChange={(e) => setCancelReason(e.target.value)}
            />
          </div>
          <AlertDialogFooter>
            <AlertDialogCancel>Đóng</AlertDialogCancel>
            <AlertDialogAction onClick={handleCancel}>Hủy phiếu</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
