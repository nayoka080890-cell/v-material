import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import api from '@/lib/api'
import type { InventorySourceCoil, TonProcessing, TonProfile } from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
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
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

function formatMoney(value: string | number) {
  const number = Number(value)
  return Number.isFinite(number) ? number.toLocaleString('vi-VN') : value
}

export interface TonCutDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  // tasks_addition/phase07/task_26.md & task_30.md: dùng chung giữa trang Gia công tôn và popup "Cắt
  // tôn" ngay trong Sales Order — nơi gọi quyết định làm gì tiếp theo với bản ghi vừa tạo/sửa.
  onSaved: (processing: TonProcessing) => void | Promise<void>
  // Khi có giá trị, dialog chuyển sang chế độ "Sửa": prefill dữ liệu cũ, gọi PATCH thay vì POST.
  editing?: TonProcessing | null
}

// tasks_addition/phase07/task_26.md — nhập liệu mới: 1 bước chọn nguồn (Product tôn + Cuộn) + độ
// dài/tấm x số tấm + loại sóng. Sản phẩm đầu ra do backend tự suy ra/tạo, không chọn tay nữa.
export function TonCutDialog({ open, onOpenChange, onSaved, editing = null }: TonCutDialogProps) {
  const isEditing = !!editing
  const [sourceOptions, setSourceOptions] = useState<InventorySourceCoil[]>([])
  const [tonProfiles, setTonProfiles] = useState<TonProfile[]>([])
  const [sourceId, setSourceId] = useState('')
  const [lengthPerSheet, setLengthPerSheet] = useState('')
  const [sheetCount, setSheetCount] = useState('')
  const [tonProfileId, setTonProfileId] = useState('')
  const [processedDate, setProcessedDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [notes, setNotes] = useState('')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (!open) return
    api
      .get<InventorySourceCoil[]>('/api/inventory/sources')
      .then(({ data }) => setSourceOptions(data.filter((s) => s.product?.product_type === 'ton')))
      .catch(() => toast.error('Không thể tải danh sách cuộn tôn.'))
    api
      .get<TonProfile[]>('/api/ton-profiles')
      .then(({ data }) => setTonProfiles(data.filter((tp) => tp.status === 'active')))
      .catch(() => toast.error('Không thể tải danh sách loại sóng.'))
  }, [open])

  useEffect(() => {
    if (!open) {
      setSourceId('')
      setLengthPerSheet('')
      setSheetCount('')
      setTonProfileId('')
      setProcessedDate(new Date().toISOString().slice(0, 10))
      setNotes('')
      setReason('')
      setErrors({})
      return
    }

    if (editing) {
      setSourceId(String(editing.source_inventory_source_id))
      setLengthPerSheet(editing.length_per_sheet ?? '')
      setSheetCount(editing.sheet_count ? String(editing.sheet_count) : '')
      setTonProfileId(editing.ton_profile_id ? String(editing.ton_profile_id) : '')
      setProcessedDate(editing.processed_date)
      setNotes(editing.notes ?? '')
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, editing?.id])

  // Mặc định chọn sẵn "11 sóng" khi tạo mới, nếu danh mục có (tasks_addition/phase07/task_26.md).
  useEffect(() => {
    if (!open || isEditing || tonProfileId) return
    const defaultProfile = tonProfiles.find((tp) => tp.name === '11 sóng') ?? tonProfiles[0]
    if (defaultProfile) setTonProfileId(String(defaultProfile.id))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tonProfiles, open])

  const selectedSource = sourceOptions.find((s) => String(s.id) === sourceId)
  const totalMeters = useMemo(() => {
    const length = Number(lengthPerSheet)
    const count = Number(sheetCount)
    return length > 0 && count > 0 ? length * count : 0
  }, [lengthPerSheet, sheetCount])

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      source_inventory_source_id: Number(sourceId),
      length_per_sheet: lengthPerSheet,
      sheet_count: Number(sheetCount),
      ton_profile_id: Number(tonProfileId),
      processed_date: processedDate,
      notes: notes || null,
      ...(isEditing ? { reason: reason || null } : {}),
    }

    try {
      const { data } = isEditing
        ? await api.patch<TonProcessing>(`/api/ton-processings/${editing!.id}`, payload)
        : await api.post<TonProcessing>('/api/ton-processings', payload)
      toast.success(isEditing ? 'Đã cập nhật gia công.' : 'Đã ghi nhận gia công.')
      onOpenChange(false)
      await onSaved(data)
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
        toast.error('Dữ liệu chưa hợp lệ, vui lòng kiểm tra lại.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>{isEditing ? 'Sửa gia công tôn' : 'Cắt tôn'}</DialogTitle>
        </DialogHeader>
        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          <div className="flex flex-col gap-2">
            <Label>Nguồn (Tôn — Cuộn)</Label>
            <Select value={sourceId} onValueChange={setSourceId}>
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn tôn + cuộn" />
              </SelectTrigger>
              <SelectContent>
                {sourceOptions.map((s) => (
                  <SelectItem key={s.id} value={String(s.id)}>
                    {s.product?.name} — {s.code} ({s.warehouse?.name}) — còn {formatMoney(Number(s.remaining_length))}m
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.source_inventory_source_id && (
              <p className="text-sm text-destructive">{errors.source_inventory_source_id[0]}</p>
            )}
            {selectedSource && (
              <p className="text-xs text-muted-foreground">
                Còn lại: {formatMoney(Number(selectedSource.remaining_length))}m
              </p>
            )}
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="tp-length">Độ dài / tấm (m)</Label>
              <Input
                id="tp-length"
                type="number"
                step="any"
                value={lengthPerSheet}
                onChange={(e) => setLengthPerSheet(e.target.value)}
              />
              {errors.length_per_sheet && (
                <p className="text-sm text-destructive">{errors.length_per_sheet[0]}</p>
              )}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="tp-sheets">Số tấm</Label>
              <Input
                id="tp-sheets"
                type="number"
                step="1"
                min="1"
                value={sheetCount}
                onChange={(e) => setSheetCount(e.target.value)}
              />
              {errors.sheet_count && <p className="text-sm text-destructive">{errors.sheet_count[0]}</p>}
            </div>
          </div>
          {totalMeters > 0 && (
            <p className="-mt-2 text-xs text-muted-foreground">
              Tổng mét cần cắt: <span className="font-medium">{formatMoney(totalMeters)}m</span>
            </p>
          )}

          <div className="flex flex-col gap-2">
            <Label>Loại sóng</Label>
            <Select value={tonProfileId} onValueChange={setTonProfileId}>
              <SelectTrigger className="w-full">
                <SelectValue placeholder="Chọn loại sóng" />
              </SelectTrigger>
              <SelectContent>
                {tonProfiles.map((tp) => (
                  <SelectItem key={tp.id} value={String(tp.id)}>
                    {tp.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {errors.ton_profile_id && <p className="text-sm text-destructive">{errors.ton_profile_id[0]}</p>}
          </div>

          <div className="flex flex-col gap-2">
            <Label htmlFor="tp-date">Ngày gia công</Label>
            <Input
              id="tp-date"
              type="date"
              value={processedDate}
              onChange={(e) => setProcessedDate(e.target.value)}
            />
          </div>

          <div className="flex flex-col gap-2">
            <Label htmlFor="tp-notes">Ghi chú</Label>
            <Input id="tp-notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
          </div>

          {isEditing && (
            <div className="flex flex-col gap-2">
              <Label htmlFor="tp-reason">Lý do sửa</Label>
              <Textarea id="tp-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
            </div>
          )}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Hủy
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? 'Đang lưu...' : 'Lưu'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
