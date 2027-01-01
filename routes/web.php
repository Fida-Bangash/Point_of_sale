<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CashDrawerController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerAdjustmentController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\CustomerReportController;
use App\Http\Controllers\CustomerStatementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\ExchangeController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\HeldBillController;
use App\Http\Controllers\HeldBillRecordController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NoteChequeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperationsReportController;
use App\Http\Controllers\PinController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfitLossController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseReportController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RateController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\SchemeController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopSettingController;
use App\Http\Controllers\ShopViewController;
use App\Http\Controllers\StockAgeController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\SubcategoryController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TimedPriceController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

$pages = function (array $names): void {
    foreach ($names as $name) {
        Route::view("/{$name}", "pages.{$name}")->name($name);
    }
};

$disabled = fn () => redirect()->route('signin')->with('status', __('Accounts are created by your administrator.'));

Route::middleware('guest')->group(function () use ($disabled) {
    Route::get('/signin', [LoginController::class, 'show'])->name('signin');
    Route::post('/signin', [LoginController::class, 'store'])->middleware('throttle:5,1');

    Route::get('/register', $disabled)->name('register');
    Route::get('/forgot-password', $disabled)->name('forgot-password');
    Route::post('/forgot-password', $disabled)->name('password.recovery');
    Route::get('/restore', $disabled)->name('restore.show');
    Route::post('/restore', $disabled)->name('restore.store');
});

Route::get('/recovery-code', $disabled)->name('recovery.show');
Route::post('/recovery-code', $disabled)->name('recovery.done');

Route::post('/language', [LanguageController::class, 'update'])->name('language.update');
Route::get('/language/{code}.js', [LanguageController::class, 'script'])->name('language.script');

Route::get('/pin', [PinController::class, 'show'])->name('pin.show');
Route::post('/pin', [PinController::class, 'unlock'])->name('pin.unlock');

$pages([
    'coming-soon', 'under-maintenance', 'error-404',
    'error-500', 'reset-password',
]);

Route::middleware('auth')->group(function () use ($pages) {

    Route::get('/media/{path}', function (string $path) {
        abort_if(str_contains($path, '..'), 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        // Every uploaded picture gets its own name, so the window may keep it
        return $disk->response($path, null, ['Cache-Control' => 'private, max-age=604800']);
    })->where('path', '.+')->name('media');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // PIN management routes (authenticated users only)
    Route::post('/pin/lock', [PinController::class, 'lock'])->name('pin.lock');
    Route::get('/pin/manage', [PinController::class, 'manage'])->name('pin.manage');
    Route::put('/pin/{user}', [PinController::class, 'update'])->name('pin.update');

    Route::post('/sync/run', [SyncController::class, 'run'])->name('sync.run');
    Route::get('/sync/status', [SyncController::class, 'status'])->name('sync.status');
    Route::post('/sync/retry', [SyncController::class, 'retry'])->name('sync.retry');

    Route::get('/', DashboardController::class)->name('index');
    $pages([
        'notification',
    ]);

    // The envelope and the bell in the header: open to everyone, each person sees only their own
    Route::get('/messages', [MessageController::class, 'index'])->name('messages');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
    Route::get('/messages/new', [MessageController::class, 'fresh'])->name('messages.fresh');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::get('/notifications/header', [NotificationController::class, 'header'])->name('notifications.header');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('/notifications/open/{key}', [NotificationController::class, 'open'])->name('notifications.open');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // =====================================================================
    // Every route below is guarded by a permission (see config/permissions.php).
    // The Super Admin passes all of them; the Super Admin decides the other roles
    // on the Roles & Permissions screen.
    // =====================================================================

    // ---- Sales & POS ----
    Route::middleware('can:pos.use')->group(function () {
        Route::get('/pos', [PosController::class, 'index'])->name('pos');
        Route::get('/pos/products', [PosController::class, 'products'])->name('pos.products');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
        Route::get('/pos/scan', [PosController::class, 'scan'])->name('pos.scan');
        Route::post('/pos/scan/attach', [PosController::class, 'attachBarcode'])->middleware('can:products.manage')->name('pos.scan.attach');
        Route::post('/pos/scan/product', [PosController::class, 'quickProduct'])->middleware('can:products.manage')->name('pos.scan.product');
        Route::get('/pos/customers', [PosController::class, 'customers'])->name('pos.customers');
        Route::post('/pos/customers', [PosController::class, 'storeCustomer'])->name('pos.customers.store');

        // Held bills (paused carts)
        Route::get('/pos/held', [HeldBillController::class, 'index'])->name('pos.held');
        Route::post('/pos/held', [HeldBillController::class, 'store'])->name('pos.held.store');
        Route::get('/pos/held/{uuid}', [HeldBillController::class, 'show'])->whereUuid('uuid')->name('pos.held.show');
        Route::delete('/pos/held/{uuid}', [HeldBillController::class, 'destroy'])->whereUuid('uuid')->name('pos.held.destroy');
    });

    Route::middleware('can:sales.view')->group(function () {
        Route::get('/sales-list', [SaleController::class, 'index'])->name('sales-list');
        Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
    });

    Route::middleware('can:quotations.view')->group(function () {
        Route::get('/quotation-list', [QuotationController::class, 'index'])->name('quotation-list');
        Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])
            ->whereNumber('quotation')->name('quotations.print');
    });

    Route::middleware('can:quotations.manage')->group(function () {
        Route::get('/quotations/products', [QuotationController::class, 'products'])->name('quotations.products');
        Route::get('/quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
        Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
        Route::get('/quotations/{quotation}/edit', [QuotationController::class, 'edit'])
            ->whereNumber('quotation')->name('quotations.edit');
        Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])
            ->whereNumber('quotation')->name('quotations.update');
        Route::post('/quotations/{quotation}/status', [QuotationController::class, 'status'])
            ->whereNumber('quotation')->name('quotations.status');
        Route::delete('/quotations/{quotation}', [QuotationController::class, 'destroy'])
            ->whereNumber('quotation')->name('quotations.destroy');
    });

    Route::post('/quotations/{quotation}/convert', [QuotationController::class, 'convert'])
        ->whereNumber('quotation')->middleware('can:quotations.convert')->name('quotations.convert');

    Route::middleware('can:sales.return')->group(function () {
        Route::get('/sales-returns', [SaleReturnController::class, 'index'])->name('sales-returns');
        Route::get('/sales-returns/{saleReturn}', [SaleReturnController::class, 'receipt'])->name('sales-returns.receipt');
        Route::get('/sales/{sale}/return', [SaleReturnController::class, 'create'])->name('sales.return.create');
        Route::post('/sales/{sale}/return', [SaleReturnController::class, 'store'])->name('sales.return.store');
    });

    // Exchanges: old goods back, new goods out, difference settled
    Route::middleware('can:sales.exchange')->group(function () {
        Route::get('/exchanges', [ExchangeController::class, 'index'])->name('exchanges');
        Route::get('/exchanges/{exchange}', [ExchangeController::class, 'receipt'])->name('exchanges.receipt');
        Route::get('/sales/{sale}/exchange', [ExchangeController::class, 'create'])->name('sales.exchange.create');
        Route::post('/sales/{sale}/exchange', [ExchangeController::class, 'store'])->name('sales.exchange.store');
    });

    // ---- Suppliers ----
    Route::middleware('can:suppliers.view')->group(function () {
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers');
        Route::get('/suppliers/{supplier}/ledger', [SupplierController::class, 'ledger'])
            ->whereNumber('supplier')->name('suppliers.ledger');
    });

    Route::middleware('can:suppliers.manage')->group(function () {
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])
            ->whereNumber('supplier')->name('suppliers.update');
    });

    Route::post('/suppliers/{supplier}/payments', [SupplierController::class, 'pay'])
        ->whereNumber('supplier')->middleware('can:suppliers.pay')->name('suppliers.payments.store');

    // ---- Stock: report, low stock alert, adjustments ----
    Route::middleware('can:inventory.view')->group(function () {
        Route::get('/inventory-report', [StockController::class, 'report'])->name('inventory-report');
        Route::get('/inventory-report.csv', [StockController::class, 'reportCsv'])->name('inventory-report.csv');
        Route::redirect('/stock-report', '/inventory-report');
        Route::get('/low-stocks', [StockController::class, 'lowStock'])->name('low-stocks');
        Route::get('/stock-adjustment', [StockController::class, 'adjustments'])->name('stock-adjustment');
        Route::get('/slow-stock', [StockAgeController::class, 'slow'])->name('slow-stock');
        Route::get('/slow-stock.csv', [StockAgeController::class, 'slowCsv'])->name('slow-stock.csv');
        Route::get('/expiry', [StockAgeController::class, 'expiry'])->name('expiry');
        Route::redirect('/expired-products', '/expiry');   // the old theme link
        // Manage Stock: every stock in / out with its reason and the balance after it
        Route::get('/manage-stocks', [OperationsReportController::class, 'stock'])->name('manage-stocks');
        Route::get('/manage-stocks.csv', [OperationsReportController::class, 'stockCsv'])->name('manage-stocks.csv');
    });

    // ---- Invoices: every bill with paid / on credit / returned ----
    Route::middleware('can:sales.view')->group(function () {
        Route::get('/invoice-report', [OperationsReportController::class, 'invoices'])->name('invoice-report');
        Route::get('/invoice-report.csv', [OperationsReportController::class, 'invoicesCsv'])->name('invoice-report.csv');
    });
    Route::post('/stock-adjustment', [StockController::class, 'storeAdjustment'])
        ->middleware('can:inventory.adjust')->name('stock-adjustment.store');

    // ---- Purchases ----
    Route::middleware('can:purchases.view')->group(function () {
        Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases');
        Route::redirect('/purchase-list', '/purchases');   // the old theme link
        Route::get('/purchase-returns', [PurchaseReturnController::class, 'index'])->name('purchase-returns');
        Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])
            ->whereNumber('purchase')->name('purchases.show');
    });

    // ---- Purchase orders, requests for goods, what to order ----
    Route::middleware('can:purchases.view')->group(function () {
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders');
        Route::get('/purchase-orders/{order}', [PurchaseOrderController::class, 'show'])
            ->whereNumber('order')->name('purchase-orders.show');
        Route::get('/reorder', [PurchaseOrderController::class, 'reorder'])->name('reorder');
    });
    Route::middleware('can:purchases.manage')->group(function () {
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::post('/purchase-orders/from-reorder', [PurchaseOrderController::class, 'fromReorder'])->name('purchase-orders.from-reorder');
        Route::get('/purchase-orders/{order}/edit', [PurchaseOrderController::class, 'edit'])->whereNumber('order')->name('purchase-orders.edit');
        Route::put('/purchase-orders/{order}', [PurchaseOrderController::class, 'update'])->whereNumber('order')->name('purchase-orders.update');
        Route::post('/purchase-orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->whereNumber('order')->name('purchase-orders.cancel');
        Route::post('/purchase-requests/{purchaseRequest}/reject', [PurchaseOrderController::class, 'rejectRequest'])->name('purchase-requests.reject');
    });
    Route::middleware('can:purchases.request')->group(function () {
        Route::get('/purchase-requests', [PurchaseOrderController::class, 'requests'])->name('purchase-requests');
        Route::post('/purchase-requests', [PurchaseOrderController::class, 'storeRequest'])->name('purchase-requests.store');
        Route::delete('/purchase-requests/{purchaseRequest}', [PurchaseOrderController::class, 'withdrawRequest'])->name('purchase-requests.withdraw');
    });

    Route::middleware('can:purchases.manage')->group(function () {
        Route::get('/purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
        Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
        Route::get('/purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->whereNumber('purchase')->name('purchases.edit');
        Route::put('/purchases/{purchase}', [PurchaseController::class, 'update'])->whereNumber('purchase')->name('purchases.update');
        Route::post('/purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->whereNumber('purchase')->name('purchases.cancel');
        Route::post('/purchases/{purchase}/returns', [PurchaseController::class, 'storeReturn'])
            ->whereNumber('purchase')->name('purchases.returns.store');
    });

    // ---- Customers & credit ----
    Route::middleware('can:customers.view')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers');
        Route::get('/customers/{customer}/ledger', [CustomerController::class, 'ledger'])->name('customers.ledger');
        Route::get('/customers/{customer}/reminder', [CustomerController::class, 'reminder'])->name('customers.reminder');
    });

    Route::middleware('can:customers.manage')->group(function () {
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    });

    // Customer payments
    Route::middleware('can:customers.payment.create')->group(function () {
        Route::post('/customers/{customer}/payments', [CustomerPaymentController::class, 'store'])->name('customers.payments.store');
        Route::get('/customers/{customer}/payments/{entry}/receipt', [CustomerPaymentController::class, 'receipt'])->name('customers.payments.receipt');
    });
    Route::post('/customers/{customer}/payments/{entry}/cancel', [CustomerPaymentController::class, 'cancel'])
        ->middleware('can:customers.payment.cancel')->name('customers.payments.cancel');

    // Statements are read-only: view / print / export
    Route::middleware('can:customers.statement')->group(function () {
        Route::get('/customers/{customer}/statement', [CustomerStatementController::class, 'show'])->name('customers.statement');
        Route::get('/customers/{customer}/statement/print', [CustomerStatementController::class, 'print'])->name('customers.statement.print');
        Route::get('/customers/{customer}/statement/csv', [CustomerStatementController::class, 'csv'])->name('customers.statement.csv');
    });

    // Changing a balance by hand
    Route::post('/customers/{customer}/adjustments', [CustomerAdjustmentController::class, 'store'])
        ->middleware('can:customers.adjust')->name('customers.adjustments.store');

    // Shop-wide credit reports
    Route::middleware('can:customers.reports')->group(function () {
        Route::get('/customer-report', [CustomerReportController::class, 'overview'])->name('customer-report');
        Route::get('/customer-report/debtors.csv', [CustomerReportController::class, 'debtorsCsv'])->name('customer-report.debtors.csv');
        Route::get('/customer-report/aging', [CustomerReportController::class, 'aging'])->name('customer-report.aging');
        Route::get('/customer-report/aging.csv', [CustomerReportController::class, 'agingCsv'])->name('customer-report.aging.csv');
        Route::get('/customer-report/collections', [CustomerReportController::class, 'collections'])->name('customer-report.collections');
        Route::get('/customer-report/collections.csv', [CustomerReportController::class, 'collectionsCsv'])->name('customer-report.collections.csv');
    });

    // ---- Cash drawer / day close ----
    Route::middleware('can:cash.operate')->group(function () {
        Route::get('/cash-drawer', [CashDrawerController::class, 'index'])->name('cash-drawer');
        Route::post('/cash-drawer/open', [CashDrawerController::class, 'open'])->name('cash-drawer.open');
        Route::post('/cash-drawer/movements', [CashDrawerController::class, 'storeMovement'])->name('cash-drawer.movements.store');
        Route::post('/cash-drawer/close', [CashDrawerController::class, 'close'])->name('cash-drawer.close');
    });

    Route::middleware('can:cash.history')->group(function () {
        Route::get('/cash-history', [CashDrawerController::class, 'history'])->name('cash-history');
        Route::get('/cash-sessions/{cashSession}', [CashDrawerController::class, 'show'])
            ->whereNumber('cashSession')->name('cash-sessions.show');
    });

    // Correct a closed day (separate permission: managers do not get it by default)
    Route::post('/cash-sessions/{cashSession}/adjustments', [CashDrawerController::class, 'adjust'])
        ->whereNumber('cashSession')->middleware('can:cash.adjust')->name('cash-sessions.adjust');

    // Accounts: where the money is (till, bank, mobile wallets)
    Route::middleware('can:accounts.view')->group(function () {
        Route::get('/accounts', [AccountController::class, 'index'])->name('accounts');
        Route::get('/accounts/{moneyAccount}', [AccountController::class, 'show'])
            ->whereNumber('moneyAccount')->name('accounts.show');
    });

    Route::middleware('can:accounts.entry')->group(function () {
        Route::post('/accounts/transfer', [AccountController::class, 'transfer'])->name('accounts.transfer');
        Route::post('/accounts/expense', [AccountController::class, 'expense'])->name('accounts.expense');
    });

    Route::middleware('can:accounts.manage')->group(function () {
        Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::put('/accounts/{moneyAccount}', [AccountController::class, 'update'])
            ->whereNumber('moneyAccount')->name('accounts.update');
        Route::post('/accounts/{moneyAccount}/adjust', [AccountController::class, 'adjust'])
            ->whereNumber('moneyAccount')->name('accounts.adjust');
    });

    // ---- Expenses & Expense Categories ----
    Route::middleware('can:expenses.view')->group(function () {
        Route::get('/expense-list', [ExpenseController::class, 'index'])->name('expense-list');
        Route::get('/expense-list/export', [ExpenseController::class, 'export'])->name('expenses.export');
        Route::get('/expense-category', [ExpenseCategoryController::class, 'index'])->name('expense-category');
    });

    Route::middleware('can:reports.view')->group(function () {
        Route::get('/expense-report', [ExpenseController::class, 'report'])->name('expense-report');
        Route::get('/profit-and-loss', ProfitLossController::class)->name('profit-and-loss');
        Route::get('/purchase-report', [PurchaseReportController::class, 'purchases'])->name('purchase-report');
        Route::get('/supplier-report', [PurchaseReportController::class, 'suppliers'])->name('supplier-report');
        Route::get('/supplier-report.csv', [PurchaseReportController::class, 'suppliersCsv'])->name('supplier-report.csv');
        Route::get('/sales-report', [ReportController::class, 'sales'])->name('sales-report');
        Route::get('/sales-report.csv', [ReportController::class, 'salesCsv'])->name('sales-report.csv');
        Route::get('/company-report', [ReportController::class, 'company'])->name('company-report');
        Route::get('/ledger', [ReportController::class, 'ledger'])->name('ledger');
        Route::get('/tax-reports', [OperationsReportController::class, 'tax'])->name('tax-reports');
        Route::get('/tax-reports.csv', [OperationsReportController::class, 'taxCsv'])->name('tax-reports.csv');
        Route::get('/purchase-order-report', [OperationsReportController::class, 'purchaseOrders'])->name('purchase-order-report');
        Route::get('/purchase-order-report.csv', [OperationsReportController::class, 'purchaseOrdersCsv'])->name('purchase-order-report.csv');
    });

    Route::post('/expenses', [ExpenseController::class, 'store'])
        ->middleware('can:accounts.entry')->name('expenses.store');

    Route::middleware('can:accounts.manage')->group(function () {
        Route::post('/expenses/{entry}/void', [ExpenseController::class, 'void'])
            ->whereNumber('entry')->name('expenses.void');
        Route::post('/expense-category', [ExpenseCategoryController::class, 'store'])
            ->name('expense-categories.store');
        Route::put('/expense-category/{category}', [ExpenseCategoryController::class, 'update'])
            ->whereNumber('category')->name('expense-categories.update');
        Route::post('/expense-category/{category}/toggle', [ExpenseCategoryController::class, 'toggle'])
            ->whereNumber('category')->name('expense-categories.toggle');
        Route::delete('/expense-category/{category}', [ExpenseCategoryController::class, 'destroy'])
            ->whereNumber('category')->name('expense-categories.destroy');
    });

    // ---- Inventory ----
    Route::middleware('can:products.view')->group(function () {
        Route::get('/product-list', [ProductController::class, 'index'])->name('product-list');
        Route::get('/products/by-code', [ProductController::class, 'byCode'])->name('products.by-code');
        Route::get('/product-details/{product}', [ProductController::class, 'show'])->name('products.show');
    });

    // ---- Today's rates, labels, import ----
    Route::middleware('can:products.view')->group(function () {
        Route::get('/rates', [RateController::class, 'index'])->name('rates');
        Route::get('/rates/print', [RateController::class, 'print'])->name('rates.print');
        Route::get('/rates/history', [RateController::class, 'history'])->name('rates.history');
        Route::get('/labels', [LabelController::class, 'index'])->name('labels');
        Route::get('/labels/print', [LabelController::class, 'print'])->name('labels.print');
        Route::redirect('/barcode', '/labels?type=barcode');   // the old theme pages
        Route::redirect('/qrcode', '/labels?type=qr');
    });
    Route::post('/rates', [RateController::class, 'update'])->middleware('can:products.rates')->name('rates.update');

    Route::middleware('can:products.manage')->group(function () {
        Route::get('/products/import', [ProductImportController::class, 'show'])->name('products.import');
        Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::post('/products/import', [ProductImportController::class, 'upload'])->name('products.import.upload');
        Route::post('/products/import/apply', [ProductImportController::class, 'apply'])->name('products.import.apply');
        Route::post('/products/import/cancel', [ProductImportController::class, 'cancel'])->name('products.import.cancel');
        Route::post('/labels/assign-barcodes', [LabelController::class, 'assignBarcodes'])->name('labels.assign');
    });

    Route::middleware('can:products.manage')->group(function () {
        Route::get('/add-product', [ProductController::class, 'create'])->name('add-product');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/edit-product/{product}', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    Route::middleware('can:catalog.manage')->group(function () {
        // Categories
        Route::get('/category-list', [CategoryController::class, 'index'])->name('category-list');
        Route::post('/category-list', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/category-list/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/category-list/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        Route::get('/sub-categories', [SubcategoryController::class, 'index'])->name('sub-categories');
        Route::post('/sub-categories', [SubcategoryController::class, 'store'])->name('sub-categories.store');
        Route::put('/sub-categories/{subcategory}', [SubcategoryController::class, 'update'])->name('sub-categories.update');
        Route::delete('/sub-categories/{subcategory}', [SubcategoryController::class, 'destroy'])->name('sub-categories.destroy');

        // Brands
        Route::get('/brand-list', [BrandController::class, 'index'])->name('brand-list');
        Route::post('/brand-list', [BrandController::class, 'store'])->name('brands.store');
        Route::put('/brand-list/{brand}', [BrandController::class, 'update'])->name('brands.update');
        Route::delete('/brand-list/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

        // Units
        Route::get('/units', [UnitController::class, 'index'])->name('units');
        Route::post('/units', [UnitController::class, 'store'])->name('units.store');
        Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');
    });

    // ---- Administration ----
    Route::middleware('can:users.manage')->group(function () {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update']);
    });

    Route::middleware('can:sync.manage')->group(function () {
        Route::get('/sync', [SyncController::class, 'index'])->name('sync');
        Route::post('/sync/settings', [SyncController::class, 'settings'])->name('sync.settings');
        Route::post('/sync/requeue', [SyncController::class, 'requeue'])->name('sync.requeue');
    });

    Route::middleware('can:backup.manage')->group(function () {
        Route::get('/backup', [BackupController::class, 'index'])->name('backup');
        Route::post('/backup', [BackupController::class, 'download'])->name('backup.download');
    });

    Route::middleware('can:updates.manage')->group(function () {
        Route::get('/updates', [UpdateController::class, 'index'])->name('updates');
        Route::post('/updates/check', [UpdateController::class, 'check'])->name('updates.check');
        Route::post('/updates/download', [UpdateController::class, 'download'])->name('updates.download');
        Route::post('/updates/install', [UpdateController::class, 'install'])->name('updates.install');
    });

    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/company-settings', [ShopSettingController::class, 'edit'])->name('company-settings');
        Route::put('/company-settings', [ShopSettingController::class, 'update'])->name('company-settings.update');
        Route::get('/tax-rates', [ShopSettingController::class, 'tax'])->name('tax-rates');
        Route::put('/tax-rates', [ShopSettingController::class, 'updateTax'])->name('tax-rates.update');

        // The receipt printer of this PC, and how the receipt looks
        Route::get('/printer-settings', [PrinterController::class, 'index'])->name('printer-settings');
        Route::put('/printer-settings', [PrinterController::class, 'update'])->name('printer-settings.update');
        Route::post('/printer-settings/test', [PrinterController::class, 'test'])->name('printer.test');
        Route::get('/printer-settings/test-page', [PrinterController::class, 'testPage'])->name('printer.test-page');
        Route::get('/receipt-design', [PrinterController::class, 'design'])->name('receipt-design');
        Route::put('/receipt-design', [PrinterController::class, 'updateDesign'])->name('receipt-design.update');
        Route::get('/receipt-design/preview', [PrinterController::class, 'preview'])->name('receipt-design.preview');
        Route::redirect('/invoice-settings', '/receipt-design');   // the old theme page
    });

    // Every receipt uses this to print straight to the printer (whoever may open the receipt may print it)
    Route::post('/print/html', [PrinterController::class, 'printHtml'])->name('printer.print-html');

    Route::get('/held-bills', [HeldBillRecordController::class, 'index'])
        ->middleware('can:held.view_all')->name('held-bills');
    Route::get('/activity-log', [ActivityLogController::class, 'index'])
        ->middleware('can:activity.view')->name('activity-log');

    // Timed prices (rates by hour / day)
    Route::middleware('can:discounts.manage')->group(function () {
        $c = TimedPriceController::class;
        Route::get('/timed-prices', [$c, 'index'])->name('timed-prices');
        Route::post('/timed-prices', [$c, 'store'])->name('timed-prices.store');
        Route::put('/timed-prices/{timedPrice}', [$c, 'update'])->name('timed-prices.update');
        Route::post('/timed-prices/{timedPrice}/toggle', [$c, 'toggle'])->name('timed-prices.toggle');
        Route::delete('/timed-prices/{timedPrice}', [$c, 'destroy'])->name('timed-prices.destroy');
    });

    // Company schemes and their claims
    Route::middleware('can:schemes.manage')->group(function () {
        $c = SchemeController::class;
        Route::get('/schemes', [$c, 'index'])->name('schemes');
        Route::post('/schemes', [$c, 'store'])->name('schemes.store');
        Route::get('/schemes/{scheme}', [$c, 'show'])->whereNumber('scheme')->name('schemes.show');
        Route::put('/schemes/{scheme}', [$c, 'update'])->whereNumber('scheme')->name('schemes.update');
        Route::post('/schemes/{scheme}/claims', [$c, 'receive'])->whereNumber('scheme')->name('schemes.receive');
    });

    // Accounting: heads, entries, balance sheet
    Route::middleware('can:accounting.manage')->group(function () {
        $c = AccountingController::class;
        Route::get('/accounting', [$c, 'index'])->name('accounting');
        Route::post('/accounting/heads', [$c, 'storeHead'])->name('accounting.heads.store');
        Route::put('/accounting/heads/{head}', [$c, 'updateHead'])->name('accounting.heads.update');
        Route::post('/accounting/entries', [$c, 'storeEntry'])->name('accounting.entries.store');
        Route::post('/accounting/entries/{entry}/reverse', [$c, 'reverse'])->name('accounting.entries.reverse');
        Route::get('/balance-sheet', [$c, 'balanceSheet'])->name('balance-sheet');
    });

    // Credit / debit notes
    Route::middleware('can:notes.manage')->group(function () {
        $c = NoteChequeController::class;
        Route::get('/account-notes', [$c, 'notes'])->name('account-notes');
        Route::post('/account-notes', [$c, 'storeNote'])->name('account-notes.store');
        Route::get('/account-notes/{note}', [$c, 'showNote'])->whereNumber('note')->name('account-notes.show');
    });

    // Cheque register
    Route::middleware('can:cheques.manage')->group(function () {
        $c = NoteChequeController::class;
        Route::get('/cheques', [$c, 'cheques'])->name('cheques');
        Route::post('/cheques', [$c, 'storeCheque'])->name('cheques.store');
        Route::post('/cheques/{cheque}/status', [$c, 'chequeStatus'])->name('cheques.status');
    });

    // Discount offers and customer discounts
    Route::middleware('can:discounts.manage')->group(function () {
        Route::get('/discounts', [DiscountController::class, 'index'])->name('discounts');
        Route::post('/discounts', [DiscountController::class, 'store'])->name('discounts.store');
        Route::put('/discounts/{rule}', [DiscountController::class, 'update'])->name('discounts.update');
        Route::post('/discounts/{rule}/toggle', [DiscountController::class, 'toggle'])->name('discounts.toggle');
        Route::delete('/discounts/{rule}', [DiscountController::class, 'destroy'])->name('discounts.destroy');
        Route::post('/discounts/customer', [DiscountController::class, 'customer'])->name('discounts.customer');
    });

    // Roles & permissions: Super Admin only
    Route::middleware('can:roles.manage')->group(function () {
        Route::get('/roles-permissions', [RolePermissionController::class, 'index'])->name('roles-permissions');
        Route::put('/roles-permissions', [RolePermissionController::class, 'update'])->name('roles-permissions.update');
        Route::post('/roles-permissions/reset', [RolePermissionController::class, 'reset'])->name('roles-permissions.reset');
    });

    Route::middleware('can:shops.manage')->group(function () {
        Route::get('/shops', [ShopController::class, 'index'])->name('shops');
        Route::post('/shops', [ShopController::class, 'store'])->name('shops.store');
        Route::post('/shops/{shop}/toggle', [ShopController::class, 'toggle'])->whereNumber('shop')->name('shops.toggle');
        Route::get('/shops/{shop}/open/sale/{uuid}', [ShopViewController::class, 'sale'])->whereNumber('shop')->whereUuid('uuid')->name('shops.view.sale');
        Route::get('/shops/{shop}/open/{section?}', [ShopViewController::class, 'show'])->whereNumber('shop')->whereIn('section', array_keys(ShopViewController::SECTIONS))->name('shops.view');
        Route::put('/shops/{shop}/password', [ShopController::class, 'resetPassword'])->whereNumber('shop')->name('shops.password');
    });

    // ---- Template pages: each one opens with the permission set in config/permissions.php ----
    foreach (config('permissions.pages') as $page => $permission) {
        Route::view("/{$page}", "pages.{$page}")->middleware("can:{$permission}")->name($page);
    }
});

if (app()->environment('local')) {
    $pages([
        'blank-page', 'data-tables', 'tables-basic',
        'lock-screen', 'chart-apex', 'chart-c3',
        'chart-flot', 'chart-js', 'chart-morris',
        'chart-peity', 'icon-feather', 'icon-flag',
        'icon-fontawesome', 'icon-ionic', 'icon-material',
        'icon-pe7', 'icon-simpleline', 'icon-themify',
        'icon-typicon', 'icon-weather', 'form-basic-inputs',
        'form-checkbox-radios', 'form-elements', 'form-fileupload',
        'form-floating-labels', 'form-grid-gutters', 'form-horizontal',
        'form-input-groups', 'form-mask', 'form-select',
        'form-select2', 'form-validation', 'form-vertical',
        'form-wizard', 'signin-2', 'signin-3',
        'register-2', 'register-3', 'forgot-password-2',
        'forgot-password-3', 'reset-password-2', 'reset-password-3',
        'email-verification', 'email-verification-2', 'email-verification-3',
        'two-step-verification', 'two-step-verification-2', 'two-step-verification-3',
        'success', 'success-2', 'success-3',
    ]);
}
