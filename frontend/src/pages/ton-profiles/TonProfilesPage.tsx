import { useEffect, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Pencil, Plus, Search, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { TonProfile } from '@/lib/master-data-types'
import { Button } from '@/components/ui/button'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import { StatusIndicator } from '@/components/StatusIndicator'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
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

interface TonProfileFormState {
  name: string
  status: string
}

const emptyForm: TonProfileFormState = { name: '', status: 'active' }

// tasks_addition/phase07/task_25.md — quản lý danh mục "loại sóng" (9 sóng, 11 sóng, sóng ngói...),
// dùng chung bởi popup Gia công tôn (Task 26) để sinh/định danh sản phẩm đầu ra.
export function TonProfilesPage() {
  const [tonProfiles, setTonProfiles] = useState<TonProfile[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<TonProfile | null>(null)
  const [form, setForm] = useState<TonProfileFormState>(emptyForm)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [deleteTarget, setDeleteTarget] = useState<TonProfile | null>(null)

  async function loadTonProfiles() {
    setIsLoading(true)
    try {
      const { data } = await api.get<TonProfile[]>('/api/ton-profiles')
      setTonProfiles(data)
    } catch {
      toast.error('Không thể tải danh sách loại sóng.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadTonProfiles()
  }, [])

  function openCreateDialog() {
    setEditing(null)
    setForm(emptyForm)
    setErrors({})
    setDialogOpen(true)
  }

  function openEditDialog(tonProfile: TonProfile) {
    setEditing(tonProfile)
    setForm({ name: tonProfile.name, status: tonProfile.status })
    setErrors({})
    setDialogOpen(true)
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    try {
      if (editing) {
        await api.patch(`/api/ton-profiles/${editing.id}`, form)
        toast.success('Đã cập nhật loại sóng.')
      } else {
        await api.post('/api/ton-profiles', form)
        toast.success('Đã tạo loại sóng.')
      }
      setDialogOpen(false)
      await loadTonProfiles()
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 422) {
        setErrors(err.response.data?.errors ?? {})
      } else {
        toast.error('Có lỗi xảy ra.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  async function handleDelete() {
    if (!deleteTarget) return
    try {
      await api.delete(`/api/ton-profiles/${deleteTarget.id}`)
      toast.success('Đã xóa loại sóng.')
      setDeleteTarget(null)
      await loadTonProfiles()
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể xóa loại sóng.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
      setDeleteTarget(null)
    }
  }

  const filteredTonProfiles = tonProfiles.filter((tp) =>
    tp.name.toLowerCase().includes(search.trim().toLowerCase())
  )

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Loại sóng (Tôn)</h1>
        <Button size="sm" onClick={openCreateDialog}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="relative max-w-xs">
        <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          placeholder="Tìm theo tên..."
          className="pl-8"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
        />
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Tên</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && filteredTonProfiles.length === 0 && (
              <TableRow>
                <TableCell colSpan={3} className="text-center text-muted-foreground">
                  {tonProfiles.length === 0
                    ? 'Chưa có loại sóng nào.'
                    : 'Không tìm thấy loại sóng phù hợp.'}
                </TableCell>
              </TableRow>
            )}
            {filteredTonProfiles.map((tp) => (
              <TableRow key={tp.id}>
                <TableCell className="font-medium">{tp.name}</TableCell>
                <TableCell className="text-center">
                  <StatusIndicator active={tp.status === 'active'} />
                </TableCell>
                <TableCell className="flex justify-end gap-2">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    onClick={() => openEditDialog(tp)}
                  >
                    <Pencil />
                  </Button>
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-destructive hover:text-destructive-dark"
                    onClick={() => setDeleteTarget(tp)}
                  >
                    <Trash2 />
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? 'Sửa loại sóng' : 'Thêm loại sóng'}</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="ton-profile-name">Tên (vd: 9 sóng, 11 sóng, Sóng ngói)</Label>
              <Input
                id="ton-profile-name"
                required
                value={form.name}
                onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              />
              {errors.name && <p className="text-sm text-destructive">{errors.name[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label>Trạng thái</Label>
              <Select
                value={form.status}
                onValueChange={(value) => setForm((f) => ({ ...f, status: value }))}
              >
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="active">Hoạt động</SelectItem>
                  <SelectItem value="inactive">Ngừng hoạt động</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <DialogFooter>
              <Button type="submit" disabled={isSubmitting}>
                {isSubmitting ? 'Đang lưu...' : 'Lưu'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <AlertDialog open={!!deleteTarget} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Xóa loại sóng "{deleteTarget?.name}"?</AlertDialogTitle>
            <AlertDialogDescription>
              Hành động này không thể hoàn tác. Loại sóng đang được sử dụng sẽ không thể xóa.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Hủy</AlertDialogCancel>
            <AlertDialogAction onClick={handleDelete}>Xóa</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
