<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\PosSyncController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\SyncStatusController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\QuantityController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UnitTypeController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReloadController;
use App\Http\Controllers\UpgradeController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\SalaryRecordController;
use App\Http\Controllers\EmployeeBalanceController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ChequeController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\SaleTemplateController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DevDatabaseController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\HeldCartController;
use App\Http\Controllers\LoyaltyController;

// Installer routes (must be before auth routes)
require __DIR__ . '/installer.php';

Route::get('/', function () {
    return redirect('login');
});

// Public receipt links. The path segment is a random token; the numeric id is
// only accepted for authenticated staff, so records cannot be enumerated.
Route::get('/receipt/{key}', [SaleController::class, 'receipt'])
    ->where('key', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('sales.receipt');

Route::get('/pending-sales-receipt/{key}', [SaleController::class, 'pendingSalesReceipt'])
    ->where('key', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1');

Route::get('/version', [UpgradeController::class, 'checkVersion']);

// Automated Backup Endpoint for external schedulers (cron.org, cron).
// The token is generated in Maintenance -> Backup Files on the master.
Route::match(['get', 'post'], '/automation/backup/run', [BackupController::class, 'automation'])
    ->middleware('throttle:5,1')
    ->name('automation.backup');

// Unified Sync API endpoints for the offline-first InfoPOS app are defined in routes/api.php

Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/summary', [DashboardController::class, 'getDashboardSummary'])->name('dashboard.summary');
    Route::post('/dashboard/sold-items-summary', [DashboardController::class, 'getSoldItemsSummary']);

    Route::get('/stores', [StoreController::class, 'index'])->name('store');
    Route::post('/store', [StoreController::class, 'store']);
    Route::post('/store/{id}', [StoreController::class, 'update']);
    Route::post('/change-store', [StoreController::class, 'changeSelectedStore'])->name('change.store');

    Route::get('/collections', [CollectionController::class, 'index'])->name('collection');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::get('/products/{id}/edit', [ProductController::class, 'find'])->name('products.find');
    Route::get('/products/search', [ProductController::class, 'searchProduct'])->name('products.search');
    // A lookup, not a write: it only reports whether a batch already exists.
    Route::post('/checkBatch', [ProductController::class, 'checkBatch'])->name('products.checkbatch');
    Route::get('/getproducts/{store_id}', [ProductController::class, 'getProductsResponse'])->name('products.getproducts');
    Route::get('/product/{batch_id}/barcode', [ProductController::class, 'getBarcode'])->name('products.barcode');
    Route::get('/product/{batch_id}/barcode-v2', [ProductController::class, 'barcodeV2'])->name('products.barcode-v2');
    Route::get('/api/products/{product_id}/batches', [ProductController::class, 'getBatches'])->name('products.getBatches');

    Route::get('/pos', [POSController::class, 'index'])->name('pos.index');
    Route::middleware('shift.required')->group(function () {
        Route::get('/pos/{sale_id}/return', [POSController::class, 'returnIndex'])->name('pos.return');
        Route::post('/pos/checkout', [POSController::class, 'checkout'])->name('pos.checkout');
        Route::post('/pos/filter', [POSController::class, 'getProductsByFilter']);
        Route::post('/pos/register', [POSController::class, 'switchRegister'])->name('pos.register');
        Route::get('/pos/{id}/edit', [POSController::class, 'editSale'])->name('pos.edit');

        Route::get('/pos/held-carts', [HeldCartController::class, 'index'])->name('held-carts.index');
        Route::post('/pos/held-carts', [HeldCartController::class, 'store'])->name('held-carts.store');
        Route::post('/pos/held-carts/{heldCart}/resume', [HeldCartController::class, 'resume'])->name('held-carts.resume');
        Route::delete('/pos/held-carts/{heldCart}', [HeldCartController::class, 'destroy'])->name('held-carts.destroy');
    });

    Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
    Route::post('/shifts/open', [ShiftController::class, 'open'])->name('shifts.open');
    Route::post('/shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close');
    Route::get('/shifts/{shift}/report', [ShiftController::class, 'report'])->name('shifts.report');

    Route::get('/loyalty/{contact}', [LoyaltyController::class, 'history'])->name('loyalty.history');
    Route::post('/loyalty/{contact}/adjust', [LoyaltyController::class, 'adjust'])->name('loyalty.adjust');

    // The counter's view on the replication: what is still waiting, and a sync
    // the cashier starts by hand.
    Route::get('/pos-sync/status', [PosSyncController::class, 'status'])->name('pos-sync.status');
    Route::post('/pos-sync/sync', [PosSyncController::class, 'sync'])->name('pos-sync.sync');

    // The master's page of its counters. Master only: a counter has no counters.
    Route::middleware(['pos.master', 'pos.till-admin'])->group(function () {
        Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
        Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
        Route::post('/clients/shop-url', [ClientController::class, 'saveShopUrl'])->name('clients.shop-url');
        Route::post('/clients/{id}/rotate', [ClientController::class, 'rotate'])->name('clients.rotate');
        Route::post('/clients/{id}/revoke', [ClientController::class, 'revoke'])->name('clients.revoke');
        Route::post('/clients/{id}/restore', [ClientController::class, 'restore'])->name('clients.restore');
        Route::post('/clients/{id}/rename', [ClientController::class, 'rename'])->name('clients.rename');
    });

    // The backup automation token is an administrator's secret: only an admin
    // may see, generate or revoke it. Both the master and a counter run their
    // own backup, so this is not master-only.
    Route::middleware(['pos.admin'])->group(function () {
        Route::get('/api/backups/automation-token', [BackupController::class, 'automationToken'])->name('backups.automation-token');
        Route::post('/api/backups/automation-token', [BackupController::class, 'generateAutomationToken'])->name('backups.automation-token.generate');
        Route::delete('/api/backups/automation-token', [BackupController::class, 'revokeAutomationToken'])->name('backups.automation-token.revoke');
    });

    // The counter's own page on the replication: what is waiting, what the
    // master refused, and what the rounds did.
    Route::get('/sync', [SyncStatusController::class, 'index'])->name('sync.index');
    Route::post('/sync/retry', [SyncStatusController::class, 'retry'])->name('sync.retry');

    Route::get('/customers', [ContactController::class, 'index'])->defaults('type', 'customer')->name('customers.index');
    Route::get('/vendors', [ContactController::class, 'index'])->defaults('type', 'vendor')->name('vendors.index');
    // A counter creates its own contacts - a walk-in customer of a sale - and
    // they go up to the master with the sale.
    Route::post('/contact', [ContactController::class, 'store'])->name('contacts.store');
    Route::post('/contact/{id}', [ContactController::class, 'update'])->name('contacts.update');
    Route::delete('/contact/{id}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('/receipt-new/{sale}', [SaleController::class, 'newReceipt'])
        ->whereNumber('sale')
        ->name('sales.receipt-new');
    Route::get('/sold-items', [SaleController::class, 'solditems'])->name('sales.items');
    Route::get('/sold-items-summary', [SaleController::class, 'soldItemSummary'])->name('sales.items.summary');
    Route::delete('/sales/{id}', [SaleController::class, 'destroy'])->name('sales.destroy');
    Route::get('/sale-notification/{id}', [SaleController::class, 'sendNotification']);

    Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::get('/purchase/create', [PurchaseController::class, 'create'])->name('purchases.create');

    Route::post('/quantity/store', [QuantityController::class, 'store'])->name('quantity.store');
    Route::get('/quantity/{stock_id}/log', [QuantityController::class, 'getAdjustmentsLog']);

    Route::post('/customer-transaction', [TransactionController::class, 'storeCustomerTransaction']);
    Route::post('/vendor-transaction', [TransactionController::class, 'storeVendorTransaction']);
    Route::get('/payments/{type}', [TransactionController::class, 'viewPayments']); //It will be purchases or sales

    Route::post('/getpayments/{type}', [TransactionController::class, 'findPayments']); //It will be purchases or sales
    Route::post('/delete-payment/{type}', [TransactionController::class, 'deletePayment']); //It will be purchases or sales
    Route::post('/getorderdetails/{type}', [ReportController::class, 'viewOrderDetails']); //It will be purchases or sales

    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::get('/settings/quote-template', [SettingController::class, 'quoteTemplate']);
    Route::get('/settings/receipt-template', [SettingController::class, 'receiptTemplate']);
    Route::get('/settings/barcode-template', [SettingController::class, 'barcodeTemplate']);
    Route::get('/settings/custom-css', [SettingController::class, 'customCSS']);
    Route::post('/settings/get-template', [SettingController::class, 'getTemplate'])->name('settings.gettemplate');

    Route::get('/api/barcode-template', [SettingController::class, 'getBarcodeTemplate'])->name('barcode.template.get');
    Route::post('/api/barcode-template/preview', [SettingController::class, 'renderBarcodeTemplatePreview'])->name('barcode.template.preview');

    Route::get('/charges', [ChargeController::class, 'index'])->name('charges.index');
    // The charges the POS page can add to a sale.
    Route::get('/api/charges/active', [ChargeController::class, 'active'])->name('charges.active');

    Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::get('/custom-fields', [CustomFieldController::class, 'index'])->name('custom-fields.index');

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');

    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::post('/employee', [EmployeeController::class, 'store'])->name('employees.store');
    Route::post('/employee/{id}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::post('/employee/{id}/delete', [EmployeeController::class, 'delete'])->name('employees.delete');

    Route::get('/payroll', [SalaryRecordController::class, 'index']);
    Route::post('/salary-records', [SalaryRecordController::class, 'store']);
    Route::post('/salary/{id}/delete', [SalaryRecordController::class, 'delete']);

    Route::post('/employee-balance', [EmployeeBalanceController::class, 'store']);
    Route::get('/employee-balance-log', [EmployeeBalanceController::class, 'balanceLog']);

    Route::middleware(['pos.admin'])->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/user/role', [UserController::class, 'userRole'])->name('user.role');
    });

    // Route::get('reports/daily',[ReportController::class, 'getDailyReport'])->name('reports.daily');
    Route::get('reports/dailycash', [ReportController::class, 'getDailyCashReport'])->name('reports.dailycash');
    Route::post('reports/dailycash', [ReportController::class, 'storeDailyCashReport'])->name('reports.store.dailycash');
    Route::get('reports/sales', [ReportController::class, 'getSalesReport'])->name('reports.sales');
    Route::get('reports/{customer}/customer-pending', [ReportController::class, 'getCustomerPendingReport']);
    Route::get('reports/{vendor}/vendor-pending', [ReportController::class, 'getVendorPendingReport']);
    Route::get('reports/{id}/customer', [ReportController::class, 'getCustomerReport'])->name('reports.customer');
    Route::get('reports/{id}/vendor', [ReportController::class, 'getVendorReport'])->name('reports.vendor');
    Route::get('reports/summary-report', [ReportController::class, 'getSummaryReport'])->name('reports.summary');

    Route::get('/reloads', [ReloadController::class, 'index']);
    Route::post('/reloads/{id}/update', [ReloadController::class, 'update']);

    Route::get('/link-storage', function () {
        Artisan::call('storage:link');
        return 'Linked with storage';
    })->middleware('pos.admin');

    // Maintenance Routes — administrator tools; application updates are
    // super-admin only.
    Route::middleware(['pos.admin'])->group(function () {
        Route::get('/maintenance', [UpgradeController::class, 'showMaintenance'])->name('maintenance.index');
        Route::post('/upload-v2', [UpgradeController::class, 'handleUploadV2'])
            ->middleware('pos.super-admin')
            ->name('maintenance.upload');
        Route::get('/api/maintenance/update/check', [UpgradeController::class, 'checkUpdate'])
            ->middleware('pos.super-admin')
            ->name('maintenance.update.check');
        Route::post('/api/maintenance/update/install', [UpgradeController::class, 'installUpdate'])
            ->middleware('pos.super-admin')
            ->name('maintenance.update.install');
        Route::get('/update', [UpgradeController::class, 'showUploadForm'])
            ->middleware('pos.super-admin')
            ->name('upload.form');
        Route::post('/upload', [UpgradeController::class, 'handleUpload'])
            ->middleware('pos.super-admin')
            ->name('upload.handle');

        // Database Management Routes
        Route::get('/api/maintenance/database/tables', [UpgradeController::class, 'getDatabaseTables']);
        Route::get('/api/maintenance/database/migrations', [UpgradeController::class, 'getMigrationStatus']);
        Route::post('/api/maintenance/database/migrate', [UpgradeController::class, 'runMigrations']);
        Route::post('/api/maintenance/database/seed', [UpgradeController::class, 'runSeeders']);
        Route::get('/api/maintenance/database/backup', [UpgradeController::class, 'backupDatabase']);
    });

    Route::get('/media', [MediaController::class, 'index']);
    Route::get('/migrate-images', [MediaController::class, 'migrateImages']);
    Route::post('/optimize-image', [MediaController::class, 'optimizeImages']);

    Route::get('/cheques', [ChequeController::class, 'index'])->name('cheques.index');
    Route::post('/cheques/store', [ChequeController::class, 'store'])->name('cheques.store');
    Route::post('/cheques/{cheque}/update', [ChequeController::class, 'update'])->name('cheques.update');
    Route::post('/cheques/{cheque}/destroy', [ChequeController::class, 'destroy'])->name('cheques.destroy');

    Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::post('/quotations/{quotation}', [QuotationController::class, 'destroy'])->name('quotations.destroy');
    Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');

    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory-items', [InventoryController::class, 'store'])->name('inventory.store');
    Route::post('/inventory-items/{id}', [InventoryController::class, 'update'])->name('inventory.update');
    Route::delete('/inventory-items/{id}', [InventoryController::class, 'destroy'])->name('inventory.destroy');
    Route::post('/inventory-single-transaction', [InventoryController::class, 'inventorySingleTransactionStore']);
    Route::get('/inventory-purchase', [InventoryController::class, 'inventoryPurchase']);
    Route::post('/inventory-purchase', [InventoryController::class, 'inventoryPurchaseStore']);
    Route::get('/inventory-logs', [InventoryController::class, 'inventoryLogs']);

    Route::resource('sale-templates', SaleTemplateController::class);

    Route::get('/clear-cache', function () {
        Artisan::call('cache:clear');
        Artisan::call('config:clear');
        Artisan::call('route:clear');
        Artisan::call('view:clear');
        Artisan::call('event:clear');
        Artisan::call('optimize:clear');

        return 'All caches cleared and configurations updated!';
    })->middleware('pos.admin');

    Route::get('/check-update', function () {
        return 'Update';
    });

    Route::middleware(['pos.admin'])->group(function () {
        Route::get('/api/backups', [BackupController::class, 'listBackups'])->name('backups.list');
        Route::delete('/api/backups/{file}', [BackupController::class, 'deleteBackup'])
            ->where('file', '[A-Za-z0-9._-]+')
            ->name('backups.delete');
        Route::get('/download-backup/{file}', [BackupController::class, 'download'])->name('backups.download');
        Route::get('/backup-now', [BackupController::class, 'downloadBackupZip'])->name('backups.download-now');
    });

    Route::post('/test-mail', function (Request $request) {
        Mail::raw('Test email', function ($message) use ($request) {
            $message->to($request->input('test_mail'))->subject('Mail received');
        });
        return 'Mail sent';
    })->middleware('pos.admin');

    Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
    Route::get('/activity-log/prune-count', [ActivityLogController::class, 'pruneCount'])->name('activity-log.prune-count');
    Route::post('/activity-log/prune', [ActivityLogController::class, 'prune'])->name('activity-log.prune');

    /*
    |--------------------------------------------------------------------------
    | Master-only writes
    |--------------------------------------------------------------------------
    |
    | A client mirrors these tables from its master: it shows them, it reads
    | them, but it may not change them - the master owns that data and the
    | next pull would overwrite whatever the counter wrote.
    |
    | Sales are the one thing a client creates, so they are not in this group.
    | The sections are the ones listed in config/pos.php under
    | pos.master_only_sections.
    |
    */

    Route::middleware('pos.master')->group(function () {
        // Products
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::post('/products/{id}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/storebatch', [ProductController::class, 'storeNewBatch'])->name('products.newbatch');
        Route::post('/productbatch/{id}', [ProductController::class, 'updateBatch'])->name('products.updatebatch');
        Route::post('/productbatch/{batch_id}/toggle-featured', [ProductController::class, 'toggleFeatured'])->name('products.toggle-featured');
        Route::post('/productbatch/{batch_id}/toggle-active', [ProductController::class, 'toggleActive'])->name('products.toggle-active');
        Route::delete('/productbatch/{batch_id}', [ProductController::class, 'deleteBatch'])->name('products.delete-batch');

        // Collections
        Route::post('/collection', [CollectionController::class, 'store']);
        Route::post('/collection/{id}', [CollectionController::class, 'update']);
        Route::delete('/collections/{id}', [CollectionController::class, 'destroy']);
        Route::post('/collections/quick-create', [CollectionController::class, 'quickCreate'])->name('collections.quick-create');

        // Purchases
        Route::post('/purchase/store', [PurchaseController::class, 'store'])->name('purchases.store');
        Route::delete('/purchases/{id}', [PurchaseController::class, 'destroy'])->name('purchases.destroy');

        // Inter-store stock transfers
        Route::get('/transfers/stock-search', [StockTransferController::class, 'stockSearch'])->name('transfers.stock-search');
        Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
        Route::get('/transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
        Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
        Route::get('/transfers/{stockTransfer}/edit', [StockTransferController::class, 'edit'])->name('transfers.edit');
        Route::post('/transfers/{stockTransfer}', [StockTransferController::class, 'update'])->name('transfers.update');
        Route::post('/transfers/{stockTransfer}/dispatch', [StockTransferController::class, 'dispatch'])->name('transfers.dispatch');
        Route::post('/transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
        Route::post('/transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');
        Route::get('/transfers/{stockTransfer}', [StockTransferController::class, 'show'])->name('transfers.show');

        // Settings
        Route::post('/settings-update', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/unit-types', [UnitTypeController::class, 'store'])->name('settings.unit-types.store');
        Route::post('/settings/unit-types/{unitType}', [UnitTypeController::class, 'update'])->name('settings.unit-types.update');
        Route::delete('/settings/unit-types/{unitType}', [UnitTypeController::class, 'destroy'])->name('settings.unit-types.destroy');
Route::post('/settings/receipt-template', [SettingController::class, 'saveReceiptTemplate'])->name('settings.receipt-template');
        Route::post('/api/barcode-template/designer', [SettingController::class, 'saveBarcodeDesignerTemplate'])->name('barcode.template.designer.save');
        Route::post('/api/email-template/sale-receipt', [SettingController::class, 'saveSaleReceiptEmailTemplate'])->name('email.template.sale-receipt.save');
        Route::post('/settings/save-template', [SettingController::class, 'updateTemplate']);
        Route::post('/settings/save-template', [SettingController::class, 'saveTemplate'])->name('settings.savetemplate');
        Route::post('/settings/custom-css', [SettingController::class, 'updateCustomCSS']);
        Route::post('/settings/module/{action}', [SettingController::class, 'updateModule']);
        Route::post('/api/barcode-template', [SettingController::class, 'saveBarcodeTemplate'])->name('barcode.template.save');

        // Charges
        Route::post('/charges', [ChargeController::class, 'store'])->name('charges.store');
        Route::put('/charges/{charge}', [ChargeController::class, 'update'])->name('charges.update');
        Route::delete('/charges/{charge}', [ChargeController::class, 'destroy'])->name('charges.destroy');

        // Payment methods
        Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
        Route::put('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
        Route::delete('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');

        // Custom fields
        Route::post('/custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
        Route::put('/custom-fields/{customField}', [CustomFieldController::class, 'update'])->name('custom-fields.update');
        Route::delete('/custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');

        // Expenses
        Route::post('/expense', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::post('/expense/{id}/delete', [ExpenseController::class, 'delete'])->name('expenses.delete');

        // Users and roles
        Route::middleware(['pos.admin'])->group(function () {
            Route::post('/user', [UserController::class, 'store'])->name('user.store');
            Route::post('/user/role', [UserController::class, 'storeRole'])->name('user.storeRole');
            Route::post('/user/{roleId}/role', [UserController::class, 'updateRole'])->name('user.updateRole');
            Route::post('/user/{id}', [UserController::class, 'update'])->name('user.update');
            Route::post('/users/{id}/deactivate', [UserController::class, 'userDeactivate'])->name('user.deactivate');
        });
    });
});

require __DIR__ . '/auth.php';
