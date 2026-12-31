<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CompanySettingController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\TaxSettingController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\SystemInfoController;
use App\Http\Controllers\DatabaseCleanupController;
use App\Http\Controllers\KeyboardShortcutController;
use Inertia\Inertia;

// Public welcome page
Route::get('/welcome', function () {
    return Inertia::render('Welcome');
})->name('welcome');

// Redirect root to dashboard for authenticated users, login for guests
Route::get('/', function () {
    if (!auth()->check()) {
        return redirect()->route('login');
    }

    return redirect()->route(auth()->user()->homeRouteName());
});

// Include authentication routes
require __DIR__.'/auth.php';

use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\PaymentController;

// Protected routes - require authentication
Route::middleware(['auth'])->group(function () {
    
    Route::middleware(['permission:expenses.read'])->group(function () {
        Route::resource('expense-categories', ExpenseCategoryController::class)->only(['index', 'show'])->whereNumber('expense_category');
        Route::resource('expenses', ExpenseController::class)->only(['index', 'show'])->whereNumber('expense');
    });
    Route::middleware(['permission:expenses.write'])->group(function () {
        Route::resource('expense-categories', ExpenseCategoryController::class)->except(['index', 'show']);
        Route::resource('expenses', ExpenseController::class)->except(['index', 'show']);
    });

    Route::middleware(['permission:dashboard.read'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/api/dashboard/data', [DashboardController::class, 'getData'])->name('api.dashboard.data');
        Route::get('/api/dashboard/parties', [DashboardController::class, 'parties'])->name('api.dashboard.parties');
        Route::get('/api/dashboard/party/{type}/{id}/pdf', [DashboardController::class, 'partySheetPdf'])->name('api.dashboard.party.pdf');
        Route::get('/api/dashboard/party/{type}/{id}', [DashboardController::class, 'partySheet'])->name('api.dashboard.party');
    });

    // Session Management
    Route::prefix('api/session')->group(function () {
        Route::get('/info', [App\Http\Controllers\SessionController::class, 'getSessionInfo'])->name('api.session.info');
        Route::post('/extend', [App\Http\Controllers\SessionController::class, 'extendSession'])->name('api.session.extend');
        Route::get('/check', [App\Http\Controllers\SessionController::class, 'checkSession'])->name('api.session.check');
        Route::get('/active', [App\Http\Controllers\SessionController::class, 'getActiveSessions'])->name('api.session.active');
        Route::get('/test', [App\Http\Controllers\TestSessionController::class, 'testSession'])->name('api.session.test');
    });

    Route::middleware(['permission:quotations.read'])->group(function () {
        Route::get('/quotations', [App\Http\Controllers\QuotationController::class, 'index'])->name('quotations.index');
        Route::get('/quotations/create', [App\Http\Controllers\QuotationController::class, 'create'])->name('quotations.create');
        Route::get('/api/quotations/table', [App\Http\Controllers\QuotationController::class, 'tableData'])->name('api.quotations.table');
        Route::get('/quotations/print/a4/{quotation}', [App\Http\Controllers\QuotationController::class, 'printA4'])->name('quotations.print.a4')->whereNumber('quotation');
        Route::get('/quotations/print/80mm/{quotation}', [App\Http\Controllers\QuotationController::class, 'print80mm'])->name('quotations.print.80mm')->whereNumber('quotation');
    });
    Route::middleware(['permission:quotations.write'])->group(function () {
        Route::post('/api/quotations', [App\Http\Controllers\QuotationController::class, 'store'])->name('api.quotations.store');
        Route::put('/api/quotations/{quotation}', [App\Http\Controllers\QuotationController::class, 'update'])->name('api.quotations.update')->whereNumber('quotation');
        Route::delete('/quotations/{quotation}', [App\Http\Controllers\QuotationController::class, 'destroy'])->name('quotations.destroy')->whereNumber('quotation');
    });

    Route::middleware(['permission:pos.read'])->group(function () {
        Route::get('/pos', [POSController::class, 'index'])->name('pos.index');
        Route::get('/sales/create', [POSController::class, 'create'])->name('sales.create');
        Route::get('/pos/print/a4/{sale}', [POSController::class, 'printA4'])->name('pos.print.a4');
        Route::get('/pos/print/80mm/{sale}', [POSController::class, 'print80mm'])->name('pos.print.80mm');
        Route::get('/pos/preview/a4/{sale}', [POSController::class, 'previewA4'])->name('pos.preview.a4');
        Route::get('/pos/preview/80mm/{sale}', [POSController::class, 'preview80mm'])->name('pos.preview.80mm');
    });
    Route::middleware(['permission:pos.write'])->group(function () {
        Route::post('/pos/checkout', [POSController::class, 'checkout'])->name('pos.checkout');
        Route::put('/pos/update/{id}', [POSController::class, 'update'])->name('pos.update');
    });

    Route::get('/customers/export', [CustomerController::class, 'export'])->middleware('permission:customers.read')->name('customers.export');
    Route::post('/customers/import', [CustomerController::class, 'import'])->middleware('permission:customers.write')->name('customers.import');
    Route::get('/customers/datatable', [CustomerController::class, 'tableData'])->middleware('permission:customers.read')->name('customers.datatable');
    Route::get('/customers/create', [CustomerController::class, 'create'])->middleware('permission:customers.write')->name('customers.create');
    Route::get('/customers', [CustomerController::class, 'index'])->middleware('permission:customers.read')->name('customers.index');
    Route::post('/customers', [CustomerController::class, 'store'])->middleware('permission:customers.write')->name('customers.store');
    Route::get('/customers/{customer}/account', [CustomerController::class, 'account'])->middleware('permission:customers.read')->name('customers.account');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->middleware('permission:customers.write')->name('customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:customers.write')->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:customers.write')->name('customers.destroy');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:customers.read')->name('customers.show');
    Route::post('/customers/{customer}/advances', [CustomerController::class, 'storeAdvance'])->middleware('permission:customers.write')->name('customers.advances.store');
    Route::post('/customers/{customerId}/pending-payments/{pendingPaymentId}/credit-payment', [CustomerController::class, 'storeCreditPayment'])->middleware('permission:customers.write')->name('customers.credit.payment');
    Route::get('/api/customers/search', [CustomerController::class, 'search'])->middleware('permission:customers.read|pos.read|quotations.read')->name('api.customers.search');
    Route::get('/api/customers/{customer}/pos-info', [CustomerController::class, 'getPosInfo'])->middleware('permission:customers.read|pos.read|quotations.read')->name('api.customers.pos-info');
    Route::get('/api/customers/{customer}/account', [CustomerController::class, 'apiAccount'])->middleware('permission:customers.read')->name('api.customers.account');
    
    Route::get('/categories/datatable', [CategoryController::class, 'tableData'])->middleware('permission:categories.read')->name('categories.datatable');
    Route::get('/categories/export', [CategoryController::class, 'export'])->middleware('permission:categories.read')->name('categories.export');
    Route::resource('categories', CategoryController::class)->only(['index', 'show'])->middleware('permission:categories.read')->whereNumber('category');
    Route::resource('categories', CategoryController::class)->except(['index', 'show'])->middleware('permission:categories.write');

    Route::get('/units/datatable', [UnitController::class, 'tableData'])->middleware('permission:units.read')->name('units.datatable');
    Route::get('/units/export', [UnitController::class, 'export'])->middleware('permission:units.read')->name('units.export');
    Route::resource('units', UnitController::class)->only(['index', 'show'])->middleware('permission:units.read')->whereNumber('unit');
    Route::resource('units', UnitController::class)->except(['index', 'show'])->middleware('permission:units.write');

    Route::get('/products/datatable', [ProductController::class, 'tableData'])->middleware('permission:products.read')->name('products.datatable');
    Route::get('/products/create', [ProductController::class, 'create'])->middleware('permission:products.write')->name('products.create');
    Route::get('/products', [ProductController::class, 'index'])->middleware('permission:products.read')->name('products.index');
    Route::post('/products', [ProductController::class, 'store'])->middleware('permission:products.write')->name('products.store');
    Route::post('/products/import', [ProductController::class, 'import'])->middleware('permission:products.write')->name('products.import');
    Route::get('/products/export', [ProductController::class, 'export'])->middleware('permission:products.read')->name('products.export');
    Route::post('/products/generate-sku', [ProductController::class, 'generateSku'])->middleware('permission:products.write')->name('products.generate-sku');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->middleware('permission:products.write')->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->middleware('permission:products.write')->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('permission:products.write')->name('products.destroy');
    Route::get('/products/{product}/barcode', [ProductController::class, 'barcode'])->middleware('permission:products.read')->name('products.barcode');
    Route::get('/products/{product}', [ProductController::class, 'show'])->middleware('permission:products.read')->name('products.show');
    
    Route::get('/suppliers/datatable', [SupplierController::class, 'tableData'])->middleware('permission:suppliers.read')->name('suppliers.datatable');
    Route::post('/suppliers/import', [SupplierController::class, 'import'])->middleware('permission:suppliers.write')->name('suppliers.import');
    Route::get('/suppliers/export', [SupplierController::class, 'export'])->middleware('permission:suppliers.read')->name('suppliers.export');
    Route::patch('/suppliers/{supplier}/toggle-status', [SupplierController::class, 'toggleStatus'])->middleware('permission:suppliers.write')->name('suppliers.toggle-status');
    Route::get('/suppliers/create', [SupplierController::class, 'create'])->middleware('permission:suppliers.write')->name('suppliers.create');
    Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('permission:suppliers.read')->name('suppliers.index');
    Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('permission:suppliers.write')->name('suppliers.store');
    Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->middleware('permission:suppliers.write')->name('suppliers.edit');
    Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('permission:suppliers.write')->name('suppliers.update');
    Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('permission:suppliers.write')->name('suppliers.destroy');
    Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('permission:suppliers.read')->name('suppliers.show');

    Route::get('/purchases/datatable', [PurchaseController::class, 'tableData'])->middleware('permission:purchases.read')->name('purchases.datatable');
    Route::get('/api/purchases/table', [PurchaseController::class, 'tableData'])->middleware('permission:purchases.read')->name('api.purchases.table');
    Route::get('/purchases/export', [PurchaseController::class, 'export'])->middleware('permission:purchases.read')->name('purchases.export');
    Route::post('/purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->middleware('permission:purchases.write')->name('purchases.receive');
    Route::patch('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->middleware('permission:purchases.write')->name('purchases.cancel');
    Route::patch('/purchases/{purchase}/update-status', [PurchaseController::class, 'updateStatus'])->middleware('permission:purchases.write')->name('purchases.update-status');
    Route::resource('purchases', PurchaseController::class)->only(['index', 'show'])->middleware('permission:purchases.read')->whereNumber('purchase');
    Route::resource('purchases', PurchaseController::class)->except(['index', 'show'])->middleware('permission:purchases.write');

    Route::get('/inventory', [InventoryController::class, 'index'])->middleware('permission:inventory.read')->name('inventory.index');
    Route::get('/api/inventory/data', [InventoryController::class, 'getData'])->middleware('permission:inventory.read')->name('api.inventory.data');
    Route::get('/inventory/datatable', [InventoryController::class, 'getData'])->middleware('permission:inventory.read')->name('inventory.datatable');
    Route::get('/api/inventory/batches/{product}', [InventoryController::class, 'getBatches'])->middleware('permission:inventory.read')->name('api.inventory.batches');
    Route::get('/api/inventory/history/{product}', [InventoryController::class, 'getHistory'])->middleware('permission:inventory.read')->name('api.inventory.history');

    Route::post('/inventory/adjust', [StockAdjustmentController::class, 'store'])->middleware('permission:inventory.write')->name('inventory.adjust');
    Route::get('/stock-adjustments/create', [StockAdjustmentController::class, 'create'])->middleware('permission:inventory.write')->name('stock-adjustments.create');
    Route::post('/stock-adjustments', [StockAdjustmentController::class, 'store'])->middleware('permission:inventory.write')->name('stock-adjustments.store');
    Route::get('/api/adjustments/batches/{product}', [StockAdjustmentController::class, 'getBatches'])->middleware('permission:inventory.read')->name('api.adjustments.batches');

    Route::get('/settings/company', [CompanySettingController::class, 'index'])->middleware('permission:settings.read')->name('settings.company');
    Route::post('/settings/company', [CompanySettingController::class, 'update'])->middleware('permission:settings.write')->name('settings.company.update');

    Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.read')->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->middleware('permission:users.write')->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.write')->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('permission:users.write')->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.write')->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.write')->name('users.destroy');

    Route::resource('roles', RoleController::class)->only(['index'])->middleware('permission:roles.read');
    Route::resource('roles', RoleController::class)->except(['index'])->middleware('permission:roles.write');
    Route::patch('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->middleware('permission:roles.write')->name('roles.permissions.update');
    Route::resource('permissions', PermissionController::class)->middleware('permission:roles.write');
    Route::patch('/permissions/{permission}/toggle', [PermissionController::class, 'toggleStatus'])->middleware('permission:roles.write')->name('permissions.toggle');

    Route::get('/api/sales/table', [SaleController::class, 'tableData'])->middleware('permission:sales.read')->name('api.sales.table');
    Route::get('/sales/export', [SaleController::class, 'export'])->middleware('permission:reports.write')->name('sales.export');

    Route::get('/registers', [RegisterController::class, 'index'])->middleware('permission:registers.read')->name('registers.index');
    Route::post('/registers/open', [RegisterController::class, 'open'])->middleware('permission:registers.write')->name('registers.open');
    Route::post('/registers/close', [RegisterController::class, 'close'])->middleware('permission:registers.write')->name('registers.close');

    Route::middleware(['permission:reports.read'])->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('/reports/purchases', [ReportController::class, 'purchases'])->name('reports.purchases');
        Route::get('/reports/profit', [ReportController::class, 'profit'])->name('reports.profit');
        Route::get('/reports/expenses', [ReportController::class, 'expenses'])->name('reports.expenses');
        Route::get('/reports/register', [\App\Http\Controllers\RegisterReportController::class, 'index'])->name('reports.register.index');
        Route::get('/reports/register/{id}', [\App\Http\Controllers\RegisterReportController::class, 'show'])->name('reports.register.show');
        Route::get('/reports/customers', [ReportController::class, 'customers'])->name('reports.customers');
        Route::get('/reports/receivables', [ReportController::class, 'receivables'])->name('reports.receivables');
        Route::get('/reports/payables', [ReportController::class, 'payables'])->name('reports.payables');
        Route::get('/reports/day-book', [ReportController::class, 'dayBook'])->name('reports.day-book');
        Route::get('/reports/tax', [ReportController::class, 'tax'])->name('reports.tax');
        Route::get('/reports/suppliers', [ReportController::class, 'suppliers'])->name('reports.suppliers');
        Route::get('/reports/stock', [ReportController::class, 'stock'])->name('reports.stock');
        Route::get('/reports/all-parties-ledger', [ReportController::class, 'allPartiesLedger'])->name('reports.all-parties-ledger');
        Route::get('/api/reports/data', [ReportController::class, 'getData'])->name('api.reports.data');
        Route::get('/reports/inventory', [ReportController::class, 'inventory'])->name('reports.inventory');
        Route::get('/reports/low-stock', [ReportController::class, 'lowStock'])->name('reports.low-stock');
    });

    Route::middleware(['permission:reports.write'])->group(function () {
        Route::get('/reports/sales/export-pdf', [ReportController::class, 'exportSalesPDF'])->name('reports.sales.export-pdf');
        Route::get('/reports/sales/export-excel', [ReportController::class, 'exportSalesExcel'])->name('reports.sales.export-excel');
        Route::get('/reports/sales/export-csv', [ReportController::class, 'exportSalesCSV'])->name('reports.sales.export-csv');
        Route::get('/reports/purchases/export-pdf', [ReportController::class, 'exportPurchasesPDF'])->name('reports.purchases.export-pdf');
        Route::get('/reports/purchases/export-excel', [ReportController::class, 'exportPurchasesExcel'])->name('reports.purchases.export-excel');
        Route::get('/reports/purchases/export-csv', [ReportController::class, 'exportPurchasesCSV'])->name('reports.purchases.export-csv');
        Route::get('/reports/profit/export-pdf', [ReportController::class, 'exportProfitPDF'])->name('reports.profit.export-pdf');
        Route::get('/reports/profit/export-excel', [ReportController::class, 'exportProfitExcel'])->name('reports.profit.export-excel');
        Route::get('/reports/profit/export-csv', [ReportController::class, 'exportProfitCSV'])->name('reports.profit.export-csv');
        Route::get('/reports/expenses/export-pdf', [ReportController::class, 'exportExpensesPDF'])->name('reports.expenses.export-pdf');
        Route::get('/reports/expenses/export-excel', [ReportController::class, 'exportExpensesExcel'])->name('reports.expenses.export-excel');
        Route::get('/reports/expenses/export-csv', [ReportController::class, 'exportExpensesCSV'])->name('reports.expenses.export-csv');
        Route::get('/reports/customers/export/pdf', [ReportController::class, 'exportCustomersPDF'])->name('reports.customers.export.pdf');
        Route::get('/reports/customers/export/csv', [ReportController::class, 'exportCustomersCSV'])->name('reports.customers.export.csv');
        Route::get('/reports/receivables/export-pdf', [ReportController::class, 'exportReceivablesPDF'])->name('reports.receivables.export-pdf');
        Route::get('/reports/payables/export-pdf', [ReportController::class, 'exportPayablesPDF'])->name('reports.payables.export-pdf');
        Route::get('/reports/suppliers/export/pdf', [ReportController::class, 'exportSuppliersPDF'])->name('reports.suppliers.export.pdf');
        Route::get('/reports/suppliers/export/csv', [ReportController::class, 'exportSuppliersCSV'])->name('reports.suppliers.export.csv');
        Route::get('/api/reports/export/top-products', [ReportController::class, 'exportTopProducts'])->name('api.reports.export.top-products');
        Route::get('/api/reports/export/top-customers', [ReportController::class, 'exportTopCustomers'])->name('api.reports.export.top-customers');
        Route::get('/api/reports/export/sales-history', [ReportController::class, 'exportSalesHistory'])->name('api.reports.export.sales-history');
    });

    Route::get('/settings', function () {
        return Inertia::render('Settings/Index');
    })->middleware('permission:settings.read|users.read|roles.read')->name('settings');

    Route::middleware(['permission:settings.read'])->group(function () {
        Route::get('/company/settings', [CompanySettingController::class, 'index'])->name('company.settings');
        Route::get('/settings/tax', [TaxSettingController::class, 'index'])->name('settings.tax');
        Route::get('/settings/backup', [BackupController::class, 'index'])->name('settings.backup');
        Route::get('/settings/backup/download/{id}', [BackupController::class, 'download'])->name('settings.backup.download');
        Route::get('/settings/system-info', [SystemInfoController::class, 'index'])->name('settings.system-info');
        Route::get('/settings/keyboard', [KeyboardShortcutController::class, 'index'])->name('settings.keyboard');
        Route::get('/admin/database-cleanup', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'index']);
    });

    Route::middleware(['permission:settings.write'])->group(function () {
        Route::post('/company/settings', [CompanySettingController::class, 'update'])->name('company.settings.update');
        Route::put('/settings/keyboard', [KeyboardShortcutController::class, 'update'])->name('settings.keyboard.update');
        Route::post('/settings/keyboard/reset', [KeyboardShortcutController::class, 'reset'])->name('settings.keyboard.reset');
        Route::post('/settings/tax', [TaxSettingController::class, 'update'])->name('settings.tax.update');
        Route::post('/settings/tax/rates', [TaxSettingController::class, 'updateRates'])->name('settings.tax.rates.update');
        Route::post('/settings/database/clear-all', [DatabaseCleanupController::class, 'clearAll'])->name('settings.database.clear-all');
        Route::post('/settings/database/clear-customers', [DatabaseCleanupController::class, 'clearCustomers'])->name('settings.database.clear-customers');
        Route::post('/settings/database/clear-suppliers', [DatabaseCleanupController::class, 'clearSuppliers'])->name('settings.database.clear-suppliers');
        Route::post('/settings/database/clear-products', [DatabaseCleanupController::class, 'clearProducts'])->name('settings.database.clear-products');
        Route::post('/settings/database/clear-sales', [DatabaseCleanupController::class, 'clearSales'])->name('settings.database.clear-sales');
        Route::post('/settings/database/clear-purchases', [DatabaseCleanupController::class, 'clearPurchases'])->name('settings.database.clear-purchases');
        Route::post('/settings/database/clear-categories', [DatabaseCleanupController::class, 'clearCategories'])->name('settings.database.clear-categories');
        Route::post('/settings/database/clear-units', [DatabaseCleanupController::class, 'clearUnits'])->name('settings.database.clear-units');
        Route::post('/admin/database-cleanup/clear-all', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearAll']);
        Route::post('/admin/database-cleanup/clear-customers', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearCustomers']);
        Route::post('/admin/database-cleanup/clear-suppliers', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearSuppliers']);
        Route::post('/admin/database-cleanup/clear-products', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearProducts']);
        Route::post('/admin/database-cleanup/clear-sales', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearSales']);
        Route::post('/admin/database-cleanup/clear-purchases', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearPurchases']);
        Route::post('/admin/database-cleanup/clear-categories', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearCategories']);
        Route::post('/admin/database-cleanup/clear-units', [\App\Http\Controllers\Admin\DatabaseCleanupController::class, 'clearUnits']);
        Route::post('/settings/backup/create', [BackupController::class, 'create'])->name('settings.backup.create');
        Route::post('/settings/backup/restore', [BackupController::class, 'restore'])->name('settings.backup.restore');
        Route::post('/settings/backup/empty', [BackupController::class, 'empty'])->name('settings.backup.empty');
        Route::delete('/settings/backup/{id}', [BackupController::class, 'delete'])->name('settings.backup.delete');
        Route::post('/settings/backup/automated', [BackupController::class, 'updateAutomated'])->name('settings.backup.automated.update');
    });

    Route::get('/sales', [SalesController::class, 'index'])->middleware('permission:sales.read')->name('sales.index');
    Route::get('/sales/{sale}', [SalesController::class, 'show'])->middleware('permission:sales.read')->name('sales.show')->whereNumber('sale');
    Route::delete('/sales/{sale}', [SalesController::class, 'destroy'])->middleware('permission:sales.write')->name('sales.destroy')->whereNumber('sale');
    Route::get('/sales/{sale}/return', [SalesController::class, 'createReturn'])->middleware('permission:sales.write')->name('sales.return.create')->whereNumber('sale');
    Route::post('/sales/{sale}/return', [SalesController::class, 'storeReturn'])->middleware('permission:sales.write')->name('sales.return.store')->whereNumber('sale');

    Route::get('/payments', [PaymentController::class, 'index'])->middleware('permission:payments.read')->name('payments.index');
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('permission:payments.write')->name('payments.store');
    Route::put('/payments/{payment}', [PaymentController::class, 'update'])->middleware('permission:payments.write')->name('payments.update');
    Route::delete('/payments/{payment}', [PaymentController::class, 'destroy'])->middleware('permission:payments.write')->name('payments.destroy');
    Route::get('/api/party-balance', [PaymentController::class, 'getPartyBalance'])->middleware('permission:payments.read')->name('api.party.balance');
    Route::get('/payments/customers', function () {
        return Inertia::render('Payments/Customers');
    })->middleware('permission:payments.read')->name('payments.customers');
    Route::get('/payments/suppliers', function () {
        return Inertia::render('Payments/Suppliers');
    })->middleware('permission:payments.read')->name('payments.suppliers');

    Route::get('/api/suppliers/search', [SupplierController::class, 'search'])->middleware('permission:suppliers.read|purchases.read|payments.read')->name('api.suppliers.search');
    Route::get('/api/suppliers/{supplier}/account', [SupplierController::class, 'apiAccount'])->middleware('permission:suppliers.read|payments.read')->name('api.suppliers.account');
    Route::post('/suppliers/{supplier}/prepayments', [SupplierController::class, 'storePrepayment'])->middleware('permission:suppliers.write|payments.write')->name('suppliers.prepayments.store');
    Route::post('/suppliers/{supplier}/payments/{purchase}', [SupplierController::class, 'storePayment'])->middleware('permission:suppliers.write|payments.write')->name('suppliers.payments.store');

    Route::middleware(['permission:sales.read|pos.read'])->group(function () {
        Route::get('/prints/invoice/{sale}/a4', [PrintController::class, 'invoiceA4'])->name('prints.invoice.a4');
        Route::get('/prints/invoice/{sale}/80mm', [PrintController::class, 'invoice80mm'])->name('prints.invoice.80mm');
        Route::get('/prints/return/{saleReturn}/a4', [PrintController::class, 'returnA4'])->name('prints.return.a4');
        Route::get('/prints/return/{saleReturn}/80mm', [PrintController::class, 'return80mm'])->name('prints.return.80mm');
    });

    Route::middleware(['permission:reports.write'])->group(function () {
        Route::get('/exports/sales/csv', [ExportController::class, 'salesCsv'])->name('exports.sales.csv');
        Route::get('/exports/sales/excel', [ExportController::class, 'salesExcel'])->name('exports.sales.excel');
        Route::get('/exports/returns/csv', [ExportController::class, 'returnsCsv'])->name('exports.returns.csv');
        Route::get('/exports/returns/excel', [ExportController::class, 'returnsExcel'])->name('exports.returns.excel');
    });
    
    // TEMPORARY: Fix suppliers table - add opening_balance column
    // Access this URL once: http://localhost:8000/fix-suppliers-table
    // Then delete this route
    Route::get('/fix-suppliers-table', function () {
        try {
            // Check if column exists
            $columns = \DB::select("SHOW COLUMNS FROM suppliers LIKE 'opening_balance'");
            
            if (count($columns) > 0) {
                return response()->json([
                    'success' => true,
                    'message' => '✓ Column already exists! No action needed.',
                    'action' => 'delete_this_route'
                ]);
            }
            
            // Add the column
            \DB::statement("ALTER TABLE `suppliers` ADD COLUMN `opening_balance` DECIMAL(12, 2) NOT NULL DEFAULT '0.00' AFTER `address`");
            
            return response()->json([
                'success' => true,
                'message' => '✓ SUCCESS! opening_balance column added to suppliers table!',
                'action' => 'You can now add suppliers with opening balance. Please delete this route from routes/web.php'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'troubleshooting' => [
                    'Check if MySQL is running in XAMPP',
                    'Verify database connection in .env file',
                    'Make sure suppliers table exists'
                ]
            ], 500);
        }
    })->middleware('permission:settings.write');
});

// Storage Link Fallback for Shared Hosting
Route::get('/storage/{extra}', function ($extra) {
    $path = storage_path('app/public/' . $extra);
    
    if (!file_exists($path)) {
        abort(404);
    }

    return response()->file($path);
})->where('extra', '.*');
