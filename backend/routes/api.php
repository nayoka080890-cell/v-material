<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\CustomerReturnController;
use App\Http\Controllers\DeliveryNoteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryAdjustmentController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductUnitConversionController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseReceivingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\TonProcessingController;
use App\Http\Controllers\TonProfileController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseTransferController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('can:manage-roles')->group(function () {
        Route::apiResource('roles', RoleController::class);
        Route::get('/permissions', [PermissionController::class, 'index']);
    });

    Route::middleware('can:manage-users')->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::patch('/users/{user}/role', [UserController::class, 'updateRole']);
    });

    Route::middleware('can:manage-units')->group(function () {
        Route::apiResource('units', UnitController::class);
    });

    Route::middleware('can:manage-products')->group(function () {
        Route::apiResource('categories', CategoryController::class);
        Route::apiResource('products', ProductController::class);
        Route::get('products/{product}/unit-conversions', [ProductUnitConversionController::class, 'index']);
        Route::post('products/{product}/unit-conversions', [ProductUnitConversionController::class, 'store']);
        Route::patch('products/{product}/unit-conversions/{unitConversion}', [ProductUnitConversionController::class, 'update']);
        Route::delete('products/{product}/unit-conversions/{unitConversion}', [ProductUnitConversionController::class, 'destroy']);
    });

    Route::middleware('can:manage-customers')->group(function () {
        Route::apiResource('customers', CustomerController::class);
    });

    Route::middleware('can:manage-suppliers')->group(function () {
        Route::apiResource('suppliers', SupplierController::class);
    });

    Route::middleware('can:manage-warehouses')->group(function () {
        Route::apiResource('warehouses', WarehouseController::class);
    });

    Route::middleware('can:manage-purchase-orders')->group(function () {
        Route::get('dashboard/purchases', [DashboardController::class, 'purchases']);
        Route::apiResource('purchase-orders', PurchaseOrderController::class)->except(['destroy']);
        Route::patch('purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel']);
    });

    Route::middleware('can:manage-purchase-receivings')->group(function () {
        Route::get('purchase-receivings', [PurchaseReceivingController::class, 'index']);
        Route::get('purchase-receivings/{purchaseReceiving}', [PurchaseReceivingController::class, 'show']);
        Route::post('purchase-receivings', [PurchaseReceivingController::class, 'store']);
    });

    Route::middleware('can:view-inventory')->group(function () {
        Route::get('dashboard/inventory', [DashboardController::class, 'inventory']);
        Route::get('inventory/stocks', [InventoryController::class, 'stocks']);
        Route::get('inventory/sources', [InventoryController::class, 'sources']);
    });

    Route::middleware('can:manage-warehouse-transfers')->group(function () {
        Route::get('warehouse-transfers', [WarehouseTransferController::class, 'index']);
        Route::get('warehouse-transfers/{warehouseTransfer}', [WarehouseTransferController::class, 'show']);
        Route::post('warehouse-transfers', [WarehouseTransferController::class, 'store']);
    });

    Route::middleware('can:manage-inventory-adjustments')->group(function () {
        Route::get('inventory-adjustments', [InventoryAdjustmentController::class, 'index']);
        Route::post('inventory-adjustments', [InventoryAdjustmentController::class, 'store']);
    });

    Route::middleware('can:manage-sales-orders')->group(function () {
        Route::get('dashboard/sales', [DashboardController::class, 'sales']);
        // Must be registered before the apiResource's GET {salesOrder} route, or these path segments would be parsed as an id.
        Route::get('sales-orders/pricing-info', [SalesOrderController::class, 'pricingInfo']);
        Route::get('sales-orders/source-allocation', [SalesOrderController::class, 'sourceAllocation']);
        Route::apiResource('sales-orders', SalesOrderController::class)->except(['destroy']);
        Route::patch('sales-orders/{salesOrder}/cancel', [SalesOrderController::class, 'cancel']);
        Route::get('sales-orders/{salesOrder}/issue-info', [SalesOrderController::class, 'issueInfo']);
    });

    Route::middleware('can:manage-delivery-notes')->group(function () {
        Route::get('delivery-notes/sales-orders', [DeliveryNoteController::class, 'deliverableSalesOrders']);
        Route::get('delivery-notes/sales-orders/{salesOrder}', [DeliveryNoteController::class, 'salesOrderProgress']);
        Route::get('delivery-notes', [DeliveryNoteController::class, 'index']);
        Route::get('delivery-notes/{deliveryNote}', [DeliveryNoteController::class, 'show']);
        Route::post('delivery-notes', [DeliveryNoteController::class, 'store']);
        Route::patch('delivery-notes/{deliveryNote}/confirm', [DeliveryNoteController::class, 'confirm']);
        Route::patch('delivery-notes/{deliveryNote}/cancel', [DeliveryNoteController::class, 'cancel']);
    });

    Route::middleware('can:manage-customer-payments')->group(function () {
        Route::get('dashboard/receivables', [DashboardController::class, 'receivables']);
        // Must be registered before the GET {customerPayment} route, or these path segments would be parsed as an id.
        Route::get('customer-payments/summary', [CustomerPaymentController::class, 'receivableSummary']);
        Route::get('customer-payments/sales-orders', [CustomerPaymentController::class, 'customerSalesOrders']);
        Route::get('customer-payments', [CustomerPaymentController::class, 'index']);
        Route::get('customer-payments/{customerPayment}', [CustomerPaymentController::class, 'show']);
        Route::post('customer-payments', [CustomerPaymentController::class, 'store']);
    });

    Route::middleware('can:manage-supplier-payments')->group(function () {
        Route::get('dashboard/payables', [DashboardController::class, 'payables']);
        // Must be registered before the GET {supplierPayment} route, or these path segments would be parsed as an id.
        Route::get('supplier-payments/summary', [SupplierPaymentController::class, 'payableSummary']);
        Route::get('supplier-payments/receivings', [SupplierPaymentController::class, 'supplierReceivings']);
        Route::get('supplier-payments/purchase-orders', [SupplierPaymentController::class, 'supplierPurchaseOrders']);
        Route::get('supplier-payments', [SupplierPaymentController::class, 'index']);
        Route::get('supplier-payments/{supplierPayment}', [SupplierPaymentController::class, 'show']);
        Route::post('supplier-payments', [SupplierPaymentController::class, 'store']);
    });

    Route::middleware('can:manage-customer-returns')->group(function () {
        Route::get('customer-returns', [CustomerReturnController::class, 'index']);
        Route::get('customer-returns/{customerReturn}', [CustomerReturnController::class, 'show']);
        Route::post('customer-returns', [CustomerReturnController::class, 'store']);
    });

    Route::middleware('can:manage-ton-processing')->group(function () {
        Route::apiResource('ton-profiles', TonProfileController::class);
        Route::get('ton-processings', [TonProcessingController::class, 'index']);
        Route::get('ton-processings/{tonProcessing}', [TonProcessingController::class, 'show']);
        Route::post('ton-processings', [TonProcessingController::class, 'store']);
        Route::patch('ton-processings/{tonProcessing}', [TonProcessingController::class, 'update']);
        Route::post('ton-processings/{tonProcessing}/cancel', [TonProcessingController::class, 'cancel']);
    });

    Route::middleware('can:view-reports')->group(function () {
        Route::get('dashboard/revenue', [ReportController::class, 'dashboardRevenue']);
        Route::get('reports/revenue', [ReportController::class, 'revenue']);
        Route::get('reports/inventory-movements', [ReportController::class, 'inventoryMovements']);
        Route::get('reports/audit-log', [ReportController::class, 'auditLog']);
    });
});
