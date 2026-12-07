import { BrowserRouter, Route, Routes } from 'react-router-dom'
import { Toaster } from '@/components/ui/sonner'
import { AppLayout } from '@/components/AppLayout'
import { ErrorBoundary } from '@/components/ErrorBoundary'
import { ProtectedRoute } from '@/components/ProtectedRoute'
import { AuthProvider } from '@/lib/auth-context'
import { HomePage } from '@/pages/HomePage'
import { LoginPage } from '@/pages/LoginPage'
import { CategoriesPage } from '@/pages/categories/CategoriesPage'
import { UnitsPage } from '@/pages/units/UnitsPage'
import { ProductsPage } from '@/pages/products/ProductsPage'
import { CustomersPage } from '@/pages/customers/CustomersPage'
import { SuppliersPage } from '@/pages/suppliers/SuppliersPage'
import { WarehousesPage } from '@/pages/warehouses/WarehousesPage'
import { InventoryPage } from '@/pages/inventory/InventoryPage'
import { WarehouseTransfersPage } from '@/pages/warehouse-transfers/WarehouseTransfersPage'
import { WarehouseTransferFormPage } from '@/pages/warehouse-transfers/WarehouseTransferFormPage'
import { WarehouseTransferDetailPage } from '@/pages/warehouse-transfers/WarehouseTransferDetailPage'
import { InventoryAdjustmentsPage } from '@/pages/inventory-adjustments/InventoryAdjustmentsPage'
import { PurchaseOrdersPage } from '@/pages/purchase-orders/PurchaseOrdersPage'
import { PurchaseOrderFormPage } from '@/pages/purchase-orders/PurchaseOrderFormPage'
import { PurchaseReceivingsPage } from '@/pages/purchase-receivings/PurchaseReceivingsPage'
import { PurchaseReceivingFormPage } from '@/pages/purchase-receivings/PurchaseReceivingFormPage'
import { PurchaseReceivingDetailPage } from '@/pages/purchase-receivings/PurchaseReceivingDetailPage'
import { SalesOrdersPage } from '@/pages/sales-orders/SalesOrdersPage'
import { SalesOrderFormPage } from '@/pages/sales-orders/SalesOrderFormPage'
import { SalesOrderIssuePage } from '@/pages/sales-orders/SalesOrderIssuePage'
import { DeliveryNotesPage } from '@/pages/delivery-notes/DeliveryNotesPage'
import { DeliveryNoteFormPage } from '@/pages/delivery-notes/DeliveryNoteFormPage'
import { DeliveryNoteDetailPage } from '@/pages/delivery-notes/DeliveryNoteDetailPage'
import { CustomerPaymentsPage } from '@/pages/customer-payments/CustomerPaymentsPage'
import { SupplierPaymentsPage } from '@/pages/supplier-payments/SupplierPaymentsPage'
import { CustomerReturnsPage } from '@/pages/customer-returns/CustomerReturnsPage'
import { CustomerReturnFormPage } from '@/pages/customer-returns/CustomerReturnFormPage'
import { CustomerReturnDetailPage } from '@/pages/customer-returns/CustomerReturnDetailPage'
import { TonProcessingsPage } from '@/pages/ton-processings/TonProcessingsPage'
import { TonProfilesPage } from '@/pages/ton-profiles/TonProfilesPage'
import { ReportsPage } from '@/pages/reports/ReportsPage'
import { RevenueReportPage } from '@/pages/reports/RevenueReportPage'
import { InventoryMovementsReportPage } from '@/pages/reports/InventoryMovementsReportPage'
import { AuditLogPage } from '@/pages/reports/AuditLogPage'

function App() {
  return (
    <ErrorBoundary>
      <BrowserRouter>
        <AuthProvider>
          <Routes>
            <Route path="/login" element={<LoginPage />} />
            <Route element={<ProtectedRoute />}>
              <Route element={<AppLayout />}>
                <Route index element={<HomePage />} />
                <Route path="products" element={<ProductsPage />} />
                <Route path="categories" element={<CategoriesPage />} />
                <Route path="units" element={<UnitsPage />} />
                <Route path="customers" element={<CustomersPage />} />
                <Route path="suppliers" element={<SuppliersPage />} />
                <Route path="warehouses" element={<WarehousesPage />} />
                <Route path="inventory" element={<InventoryPage />} />
                <Route path="warehouse-transfers" element={<WarehouseTransfersPage />} />
                <Route path="warehouse-transfers/create" element={<WarehouseTransferFormPage />} />
                <Route path="warehouse-transfers/:id" element={<WarehouseTransferDetailPage />} />
                <Route path="inventory-adjustments" element={<InventoryAdjustmentsPage />} />
                <Route path="purchase-orders" element={<PurchaseOrdersPage />} />
                <Route path="purchase-orders/create" element={<PurchaseOrderFormPage />} />
                <Route path="purchase-orders/:id" element={<PurchaseOrderFormPage />} />
                <Route path="purchase-receivings" element={<PurchaseReceivingsPage />} />
                <Route path="purchase-receivings/create" element={<PurchaseReceivingFormPage />} />
                <Route path="purchase-receivings/:id" element={<PurchaseReceivingDetailPage />} />
                <Route path="sales-orders" element={<SalesOrdersPage />} />
                <Route path="sales-orders/create" element={<SalesOrderFormPage />} />
                <Route path="sales-orders/:id" element={<SalesOrderFormPage />} />
                <Route path="sales-orders/:id/issue" element={<SalesOrderIssuePage />} />
                <Route path="delivery-notes" element={<DeliveryNotesPage />} />
                <Route path="delivery-notes/create" element={<DeliveryNoteFormPage />} />
                <Route path="delivery-notes/:id" element={<DeliveryNoteDetailPage />} />
                <Route path="customer-payments" element={<CustomerPaymentsPage />} />
                <Route path="supplier-payments" element={<SupplierPaymentsPage />} />
                <Route path="customer-returns" element={<CustomerReturnsPage />} />
                <Route path="customer-returns/create" element={<CustomerReturnFormPage />} />
                <Route path="customer-returns/:id" element={<CustomerReturnDetailPage />} />
                <Route path="ton-processings" element={<TonProcessingsPage />} />
                <Route path="ton-profiles" element={<TonProfilesPage />} />
                <Route path="reports" element={<ReportsPage />} />
                <Route path="reports/revenue" element={<RevenueReportPage />} />
                <Route path="reports/inventory-movements" element={<InventoryMovementsReportPage />} />
                <Route path="reports/audit-log" element={<AuditLogPage />} />
              </Route>
            </Route>
          </Routes>
        </AuthProvider>
      </BrowserRouter>
      <Toaster />
    </ErrorBoundary>
  )
}

export default App
