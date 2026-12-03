import { useEffect, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Pencil, Plus, Search, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { Supplier } from '@/lib/master-data-types'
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

interface SupplierFormState {
  name: string
  phone: string
  address: string
  contact_name: string
  status: string
}

const emptyForm: SupplierFormState = {
  name: '',
  phone: '',
  address: '',
  contact_name: '',
  status: 'active',
}

export function SuppliersPage() {
  const [suppliers, setSuppliers] = useState<Supplier[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<Supplier | null>(null)
  const [form, setForm] = useState<SupplierFormState>(emptyForm)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [deleteTarget, setDeleteTarget] = useState<Supplier | null>(null)

  async function loadSuppliers(searchTerm: string) {
    setIsLoading(true)
    try {
      const { data } = await api.get<Supplier[]>('/api/suppliers', {
        params: searchTerm ? { search: searchTerm } : undefined,
      })
      setSuppliers(data)
    } catch {
      toast.error('Không thể tải danh sách nhà cung cấp.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    loadSuppliers(debouncedSearch)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch])

  function openCreateDialog() {
    setEditing(null)
    setForm(emptyForm)
    setErrors({})
    setDialogOpen(true)
  }

  function openEditDialog(supplier: Supplier) {
    setEditing(supplier)
    setForm({
      name: supplier.name,
      phone: supplier.phone ?? '',
      address: supplier.address ?? '',
      contact_name: supplier.contact_name ?? '',
      status: supplier.status,
    })
    setErrors({})
    setDialogOpen(true)
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    try {
      if (editing) {
        await api.patch(`/api/suppliers/${editing.id}`, form)
        toast.success('Đã cập nhật nhà cung cấp.')
      } else {
        await api.post('/api/suppliers', form)
        toast.success('Đã tạo nhà cung cấp.')
      }
      setDialogOpen(false)
      await loadSuppliers(debouncedSearch)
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
      await api.delete(`/api/suppliers/${deleteTarget.id}`)
      toast.success('Đã xóa nhà cung cấp.')
      setDeleteTarget(null)
      await loadSuppliers(debouncedSearch)
    } catch (err) {
      if (isAxiosError(err) && err.response?.status === 409) {
        toast.error(err.response.data?.message ?? 'Không thể xóa nhà cung cấp.')
      } else {
        toast.error('Có lỗi xảy ra.')
      }
      setDeleteTarget(null)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Nhà cung cấp</h1>
        <Button size="sm" onClick={openCreateDialog}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="relative max-w-xs">
        <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          placeholder="Tìm theo tên hoặc số điện thoại..."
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
              <TableHead>Điện thoại</TableHead>
              <TableHead>Địa chỉ</TableHead>
              <TableHead>Người liên hệ</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && suppliers.length === 0 && (
              <TableRow>
                <TableCell colSpan={6} className="text-center text-muted-foreground">
                  {debouncedSearch ? 'Không tìm thấy nhà cung cấp phù hợp.' : 'Chưa có nhà cung cấp nào.'}
                </TableCell>
              </TableRow>
            )}
            {suppliers.map((supplier) => (
              <TableRow key={supplier.id}>
                <TableCell className="font-medium">{supplier.name}</TableCell>
                <TableCell>{supplier.phone ?? '—'}</TableCell>
                <TableCell className="text-muted-foreground">{supplier.address ?? '—'}</TableCell>
                <TableCell>{supplier.contact_name ?? '—'}</TableCell>
                <TableCell className="text-center">
                  <StatusIndicator active={supplier.status === 'active'} />
                </TableCell>
                <TableCell className="flex justify-end gap-2">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    onClick={() => openEditDialog(supplier)}
                  >
                    <Pencil />
                  </Button>
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-destructive hover:text-destructive-dark"
                    onClick={() => setDeleteTarget(supplier)}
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
            <DialogTitle>{editing ? 'Sửa nhà cung cấp' : 'Thêm nhà cung cấp'}</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="supplier-name">Tên</Label>
              <Input
                id="supplier-name"
                required
                value={form.name}
                onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              />
              {errors.name && <p className="text-sm text-destructive">{errors.name[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="supplier-phone">Số điện thoại</Label>
              <Input
                id="supplier-phone"
                value={form.phone}
                onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))}
              />
              {errors.phone && <p className="text-sm text-destructive">{errors.phone[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="supplier-address">Địa chỉ</Label>
              <Input
                id="supplier-address"
                value={form.address}
                onChange={(e) => setForm((f) => ({ ...f, address: e.target.value }))}
              />
              {errors.address && <p className="text-sm text-destructive">{errors.address[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="supplier-contact">Người liên hệ</Label>
              <Input
                id="supplier-contact"
                value={form.contact_name}
                onChange={(e) => setForm((f) => ({ ...f, contact_name: e.target.value }))}
              />
              {errors.contact_name && <p className="text-sm text-destructive">{errors.contact_name[0]}</p>}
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
            <AlertDialogTitle>Xóa nhà cung cấp "{deleteTarget?.name}"?</AlertDialogTitle>
            <AlertDialogDescription>Hành động này không thể hoàn tác.</AlertDialogDescription>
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
