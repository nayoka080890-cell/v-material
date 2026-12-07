import { useEffect, useState, type FormEvent } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { Pencil, Plus, Search, Trash2 } from 'lucide-react'
import api from '@/lib/api'
import type { Category, Product, ProductUnitConversion, Unit } from '@/lib/master-data-types'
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
import { productTypeLabels } from '@/lib/product-type'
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

interface ProductFormState {
  sku: string
  name: string
  category_id: string
  unit_id: string
  purchase_unit_id: string
  sale_unit_id: string
  product_type: string
  specification: string
  length: string
  width: string
  thickness: string
  weight: string
  purchase_price: string
  selling_price: string
  status: string
}

const emptyForm: ProductFormState = {
  sku: '',
  name: '',
  category_id: '',
  unit_id: '',
  purchase_unit_id: '',
  sale_unit_id: '',
  product_type: 'standard',
  specification: '',
  length: '',
  width: '',
  thickness: '',
  weight: '',
  purchase_price: '',
  selling_price: '',
  status: 'active',
}

import { formatMoney } from '@/utils/format'

export function ProductsPage() {
  const [products, setProducts] = useState<Product[]>([])
  const [categories, setCategories] = useState<Category[]>([])
  const [units, setUnits] = useState<Unit[]>([])
  const [isLoading, setIsLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [editing, setEditing] = useState<Product | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<Product | null>(null)

  async function loadMasterData() {
    try {
      const [categoriesRes, unitsRes] = await Promise.all([
        api.get<Category[]>('/api/categories'),
        api.get<Unit[]>('/api/units'),
      ])
      setCategories(categoriesRes.data)
      setUnits(unitsRes.data)
    } catch {
      toast.error('Không thể tải danh mục/đơn vị.')
    }
  }

  async function loadProducts(searchTerm: string) {
    setIsLoading(true)
    try {
      const { data } = await api.get<Product[]>('/api/products', {
        params: searchTerm ? { search: searchTerm } : undefined,
      })
      setProducts(data)
    } catch {
      toast.error('Không thể tải dữ liệu sản phẩm.')
    } finally {
      setIsLoading(false)
    }
  }

  useEffect(() => {
    loadMasterData()
  }, [])

  useEffect(() => {
    const timeout = setTimeout(() => setDebouncedSearch(search), 300)
    return () => clearTimeout(timeout)
  }, [search])

  useEffect(() => {
    loadProducts(debouncedSearch)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debouncedSearch])

  function openCreateDialog() {
    setEditing(null)
    setDialogOpen(true)
  }

  function openEditDialog(product: Product) {
    setEditing(product)
    setDialogOpen(true)
  }

  async function handleDelete() {
    if (!deleteTarget) return
    try {
      await api.delete(`/api/products/${deleteTarget.id}`)
      toast.success('Đã xóa sản phẩm.')
      setDeleteTarget(null)
      await loadProducts(debouncedSearch)
    } catch {
      toast.error('Không thể xóa sản phẩm.')
      setDeleteTarget(null)
    }
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-page-title font-semibold">Sản phẩm</h1>
        <Button size="sm" onClick={openCreateDialog}>
          <Plus /> Thêm mới
        </Button>
      </div>

      <div className="relative max-w-xs">
        <Search className="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
        <Input
          placeholder="Tìm theo tên hoặc SKU..."
          className="pl-8"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
        />
      </div>

      <div className="border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Nhóm hàng</TableHead>
              <TableHead>Danh mục</TableHead>
              <TableHead>SKU</TableHead>
              <TableHead>Tên</TableHead>
              <TableHead>Đơn vị</TableHead>
              <TableHead className="text-right">Giá mua</TableHead>
              <TableHead className="w-[100px] text-center">Trạng thái</TableHead>
              <TableHead className="w-[100px] text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {!isLoading && products.length === 0 && (
              <TableRow>
                <TableCell colSpan={9} className="text-center text-muted-foreground">
                  {debouncedSearch ? 'Không tìm thấy sản phẩm phù hợp.' : 'Chưa có sản phẩm nào.'}
                </TableCell>
              </TableRow>
            )}
            {products.map((product) => (
              <TableRow key={product.id}>
                <TableCell>{productTypeLabels[product.product_type] ?? product.product_type}</TableCell>
                <TableCell>{product.category?.name ?? '—'}</TableCell>
                <TableCell className="font-mono text-xs">{product.sku}</TableCell>
                <TableCell className="font-medium">{product.name}</TableCell>                
                <TableCell>
                  {product.sale_unit ? `${product.sale_unit?.symbol}` : ''}
                </TableCell>
                <TableCell className="text-right">{formatMoney(product.purchase_price)}</TableCell>
                <TableCell className="text-center">
                  <StatusIndicator active={product.status === 'active'} />
                </TableCell>
                <TableCell className="flex justify-end gap-2">
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-info hover:text-info-dark"
                    onClick={() => openEditDialog(product)}
                  >
                    <Pencil />
                  </Button>
                  <Button
                    variant="outline"
                    size="icon-sm"
                    className="text-destructive hover:text-destructive-dark"
                    onClick={() => setDeleteTarget(product)}
                  >
                    <Trash2 />
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <ProductDialog
        open={dialogOpen}
        onOpenChange={setDialogOpen}
        product={editing}
        categories={categories}
        units={units}
        onSaved={() => loadProducts(debouncedSearch)}
      />

      <AlertDialog open={!!deleteTarget} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Xóa sản phẩm "{deleteTarget?.name}"?</AlertDialogTitle>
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

interface ProductDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  product: Product | null
  categories: Category[]
  units: Unit[]
  onSaved: () => Promise<void> | void
}

function ProductDialog({ open, onOpenChange, product, categories, units, onSaved }: ProductDialogProps) {
  const [form, setForm] = useState<ProductFormState>(emptyForm)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [isSubmitting, setIsSubmitting] = useState(false)

  useEffect(() => {
    if (!open) return
    if (product) {
      setForm({
        sku: product.sku,
        name: product.name,
        category_id: String(product.category_id),
        unit_id: String(product.unit_id),
        purchase_unit_id: product.purchase_unit_id ? String(product.purchase_unit_id) : '',
        sale_unit_id: product.sale_unit_id ? String(product.sale_unit_id) : '',
        product_type: product.product_type,
        specification: product.specification ?? '',
        length: product.length ?? '',
        width: product.width ?? '',
        thickness: product.thickness ?? '',
        weight: product.weight ?? '',
        purchase_price: product.purchase_price,
        selling_price: product.selling_price,
        status: product.status,
      })
    } else {
      setForm(emptyForm)
    }
    setErrors({})
  }, [open, product])

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setIsSubmitting(true)
    setErrors({})

    const payload = {
      sku: form.sku,
      name: form.name,
      category_id: Number(form.category_id),
      unit_id: Number(form.unit_id),
      purchase_unit_id: form.purchase_unit_id ? Number(form.purchase_unit_id) : null,
      sale_unit_id: form.sale_unit_id ? Number(form.sale_unit_id) : null,
      product_type: form.product_type,
      specification: form.specification || null,
      length: form.length || null,
      width: form.width || null,
      thickness: form.thickness || null,
      weight: form.weight || null,
      purchase_price: form.purchase_price,
      selling_price: form.selling_price,
      status: form.status,
    }

    try {
      if (product) {
        await api.patch(`/api/products/${product.id}`, payload)
        toast.success('Đã cập nhật sản phẩm.')
      } else {
        await api.post('/api/products', payload)
        toast.success('Đã tạo sản phẩm.')
      }
      onOpenChange(false)
      await onSaved()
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

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[85vh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{product ? 'Sửa sản phẩm' : 'Thêm sản phẩm'}</DialogTitle>
        </DialogHeader>
        <form onSubmit={handleSubmit} className="flex flex-col gap-4">
          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-sku">SKU</Label>
              <Input
                id="product-sku"
                required
                value={form.sku}
                onChange={(e) => setForm((f) => ({ ...f, sku: e.target.value }))}
              />
              {errors.sku && <p className="text-sm text-destructive">{errors.sku[0]}</p>}
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-name">Tên sản phẩm</Label>
              <Input
                id="product-name"
                required
                value={form.name}
                onChange={(e) => setForm((f) => ({ ...f, name: e.target.value }))}
              />
              {errors.name && <p className="text-sm text-destructive">{errors.name[0]}</p>}
            </div>
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label>Danh mục</Label>
              <Select
                value={form.category_id}
                onValueChange={(value) => setForm((f) => ({ ...f, category_id: value }))}
              >
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Chọn danh mục" />
                </SelectTrigger>
                <SelectContent>
                  {categories.map((c) => (
                    <SelectItem key={c.id} value={String(c.id)}>
                      {c.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {errors.category_id && (
                <p className="text-sm text-destructive">{errors.category_id[0]}</p>
              )}
            </div>
            <div className="flex flex-col gap-2">
              <Label>Đơn vị tồn kho (gốc)</Label>
              <Select
                value={form.unit_id}
                onValueChange={(value) => setForm((f) => ({ ...f, unit_id: value }))}
              >
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Chọn đơn vị" />
                </SelectTrigger>
                <SelectContent>
                  {units.map((u) => (
                    <SelectItem key={u.id} value={String(u.id)}>
                      {u.name} ({u.symbol})
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {errors.unit_id && <p className="text-sm text-destructive">{errors.unit_id[0]}</p>}
            </div>
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div className="flex flex-col gap-2">
              <Label>Đơn vị mua (nếu khác)</Label>
              <Select
                value={form.purchase_unit_id || 'none'}
                onValueChange={(value) =>
                  setForm((f) => ({ ...f, purchase_unit_id: value === 'none' ? '' : value }))
                }
              >
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Giống đơn vị tồn kho" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">— Giống đơn vị tồn kho —</SelectItem>
                  {units.map((u) => (
                    <SelectItem key={u.id} value={String(u.id)}>
                      {u.name} ({u.symbol})
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="flex flex-col gap-2">
              <Label>Đơn vị bán (nếu khác)</Label>
              <Select
                value={form.sale_unit_id || 'none'}
                onValueChange={(value) =>
                  setForm((f) => ({ ...f, sale_unit_id: value === 'none' ? '' : value }))
                }
              >
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Giống đơn vị tồn kho" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">— Giống đơn vị tồn kho —</SelectItem>
                  {units.map((u) => (
                    <SelectItem key={u.id} value={String(u.id)}>
                      {u.name} ({u.symbol})
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          </div>

          <div className="flex flex-col gap-2">
            <Label>Nhóm hàng đặc biệt</Label>
            <Select
              value={form.product_type}
              onValueChange={(value) => setForm((f) => ({ ...f, product_type: value }))}
            >
              <SelectTrigger className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="standard">Thường</SelectItem>
                <SelectItem value="ton">Tôn (nhập theo cuộn, tính giá theo kg)</SelectItem>
                <SelectItem value="sat">Sắt (nhập theo bó, tính giá theo kg)</SelectItem>
                <SelectItem value="van">Ván (nhập theo tấm, tính giá theo m³)</SelectItem>
              </SelectContent>
            </Select>
          </div>

          <div className="flex flex-col gap-2">
            <Label htmlFor="product-spec">Quy cách</Label>
            <Input
              id="product-spec"
              placeholder="VD: Tôn 9 sóng, dày 0.45mm"
              value={form.specification}
              onChange={(e) => setForm((f) => ({ ...f, specification: e.target.value }))}
            />
          </div>

          <div className="grid grid-cols-4 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-length">Chiều dài</Label>
              <Input
                id="product-length"
                type="number"
                step="any"
                value={form.length}
                onChange={(e) => setForm((f) => ({ ...f, length: e.target.value }))}
              />
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-width">Chiều rộng</Label>
              <Input
                id="product-width"
                type="number"
                step="any"
                value={form.width}
                onChange={(e) => setForm((f) => ({ ...f, width: e.target.value }))}
              />
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-thickness">Độ dày</Label>
              <Input
                id="product-thickness"
                type="number"
                step="any"
                value={form.thickness}
                onChange={(e) => setForm((f) => ({ ...f, thickness: e.target.value }))}
              />
            </div>
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-weight">Trọng lượng</Label>
              <Input
                id="product-weight"
                type="number"
                step="any"
                value={form.weight}
                onChange={(e) => setForm((f) => ({ ...f, weight: e.target.value }))}
              />
            </div>
          </div>

          <div className="grid grid-cols-3 gap-4">
            <div className="flex flex-col gap-2">
              <Label htmlFor="product-purchase-price">Giá mua</Label>
              <Input
                id="product-purchase-price"
                type="number"
                step="any"
                placeholder="Để trống nếu chưa biết"
                value={Number(form.purchase_price)}
                onChange={(e) => setForm((f) => ({ ...f, purchase_price: e.target.value }))}
              />
              <p className="text-xs text-muted-foreground">
                Không bắt buộc — sẽ tự cập nhật theo giá thực tế sau lần nhập hàng đầu tiên.
              </p>
              {errors.purchase_price && (
                <p className="text-sm text-destructive">{errors.purchase_price[0]}</p>
              )}
            </div>
            
            <div className="flex flex-col gap-2">
              <Label>Trạng thái</Label>
              <Select
                value={form.status}
                onValueChange={(value) => setForm((f) => ({ ...f, status: value }))}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="active">Hoạt động</SelectItem>
                  <SelectItem value="inactive">Ngừng hoạt động</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>

          <DialogFooter>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting ? 'Đang lưu...' : 'Lưu'}
            </Button>
          </DialogFooter>
        </form>

        {product && <UnitConversionsSection product={product} units={units} />}
      </DialogContent>
    </Dialog>
  )
}

interface UnitConversionsSectionProps {
  product: Product
  units: Unit[]
}

// interface ConversionFormState {
//   from_unit_id: string
//   to_unit_id: string
//   factor: string
//   note: string
// }

// const emptyConversionForm: ConversionFormState = {
//   from_unit_id: '',
//   to_unit_id: '',
//   factor: '',
//   note: '',
// }

// units
function UnitConversionsSection({ product }: UnitConversionsSectionProps) {
  const [conversions, setConversions] = useState<ProductUnitConversion[]>([])
  const [isLoading, setIsLoading] = useState(true)
  // const [form, setForm] = useState<ConversionFormState>(emptyConversionForm)
  // const [isSubmitting, setIsSubmitting] = useState(false)

  async function loadConversions() {
    setIsLoading(true)
    try {
      const { data } = await api.get<ProductUnitConversion[]>(
        `/api/products/${product.id}/unit-conversions`
      )
      setConversions(data)
    } catch {
      toast.error('Không thể tải quy đổi đơn vị.')
    } finally {
      setIsLoading(false)
    }
  }

  {isLoading ? (
  <p>Loading conversions...</p>
) : conversions.length === 0 ? (
  <p>Chưa có quy đổi đơn vị.</p>
) : (
  conversions.map((conversion) => (
    <div key={conversion.id}>
      {JSON.stringify(conversion)}
    </div>
  ))
)}

  useEffect(() => {
    loadConversions()
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [product.id])

  // async function handleAdd(event: FormEvent<HTMLFormElement>) {
  //   event.preventDefault()
  //   setIsSubmitting(true)
  //   try {
  //     await api.post(`/api/products/${product.id}/unit-conversions`, {
  //       from_unit_id: Number(form.from_unit_id),
  //       to_unit_id: Number(form.to_unit_id),
  //       factor: form.factor,
  //       note: form.note || null,
  //     })
  //     toast.success('Đã thêm quy đổi.')
  //     setForm(emptyConversionForm)
  //     await loadConversions()
  //   } catch (err) {
  //     if (isAxiosError(err) && err.response?.status === 422) {
  //       const errors = (err.response.data?.errors ?? {}) as Record<string, string[]>
  //       const message = Object.values(errors)[0]?.[0] ?? 'Dữ liệu không hợp lệ.'
  //       toast.error(message)
  //     } else {
  //       toast.error('Có lỗi xảy ra.')
  //     }
  //   } finally {
  //     setIsSubmitting(false)
  //   }
  // }

  // async function handleDelete(conversion: ProductUnitConversion) {
  //   try {
  //     await api.delete(`/api/products/${product.id}/unit-conversions/${conversion.id}`)
  //     toast.success('Đã xóa quy đổi.')
  //     await loadConversions()
  //   } catch {
  //     toast.error('Không thể xóa quy đổi.')
  //   }
  // }

  return (
    <div className="flex flex-col gap-3 border-t pt-4">
      {/* <h3 className="text-sm font-semibold">Quy đổi đơn vị cho sản phẩm này</h3>
      <p className="text-xs text-muted-foreground">
        VD: 1 m Tôn = 2.5 kg (tùy khổ và độ dày của sản phẩm này).
      </p>
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead>Từ</TableHead>
            <TableHead>Sang</TableHead>
            <TableHead>Hệ số</TableHead>
            <TableHead>Ghi chú</TableHead>
            <TableHead className="w-[100px] text-right">Thao tác</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {!isLoading && conversions.length === 0 && (
            <TableRow>
              <TableCell colSpan={5} className="text-center text-muted-foreground">
                Chưa có quy đổi nào.
              </TableCell>
            </TableRow>
          )}
          {conversions.map((conversion) => (
            <TableRow key={conversion.id}>
              <TableCell>{conversion.from_unit?.symbol}</TableCell>
              <TableCell>{conversion.to_unit?.symbol}</TableCell>
              <TableCell>{conversion.factor}</TableCell>
              <TableCell className="text-muted-foreground">{conversion.note ?? '—'}</TableCell>
              <TableCell className="text-right">
                <Button
                  variant="outline"
                  size="icon-sm"
                  className="text-destructive hover:text-destructive-dark"
                  onClick={() => handleDelete(conversion)}
                >
                  <Trash2 />
                </Button>
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>

      <form onSubmit={handleAdd} className="flex flex-wrap items-end gap-2">
        <div className="flex flex-col gap-1">
          <Label className="text-xs">Từ đơn vị</Label>
          <Select
            value={form.from_unit_id}
            onValueChange={(value) => setForm((f) => ({ ...f, from_unit_id: value }))}
          >
            <SelectTrigger size="sm" className="w-32">
              <SelectValue placeholder="Từ" />
            </SelectTrigger>
            <SelectContent>
              {units.map((u) => (
                <SelectItem key={u.id} value={String(u.id)}>
                  {u.symbol}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex flex-col gap-1">
          <Label className="text-xs">Sang đơn vị</Label>
          <Select
            value={form.to_unit_id}
            onValueChange={(value) => setForm((f) => ({ ...f, to_unit_id: value }))}
          >
            <SelectTrigger size="sm" className="w-32">
              <SelectValue placeholder="Sang" />
            </SelectTrigger>
            <SelectContent>
              {units.map((u) => (
                <SelectItem key={u.id} value={String(u.id)}>
                  {u.symbol}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex flex-col gap-1">
          <Label className="text-xs">Hệ số</Label>
          <Input
            type="number"
            step="any"
            required
            className="w-28"
            value={form.factor}
            onChange={(e) => setForm((f) => ({ ...f, factor: e.target.value }))}
          />
        </div>
        <div className="flex flex-col gap-1">
          <Label className="text-xs">Ghi chú</Label>
          <Input
            className="w-48"
            value={form.note}
            onChange={(e) => setForm((f) => ({ ...f, note: e.target.value }))}
          />
        </div>
        <Button type="submit" size="sm" disabled={isSubmitting}>
          <Plus /> Thêm
        </Button>
      </form> */}
    </div>
  )
}
