<?php

use App\Http\Controllers\Web\AdminController;
use App\Http\Controllers\Web\FinanceController;
use App\Http\Controllers\Web\InventoryController;
use App\Http\Controllers\Web\ParcelController;
use App\Http\Controllers\Web\PosController;
use App\Http\Controllers\Web\ProductReportController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\SellerController;
use App\Http\Controllers\Web\SettingsController;
use App\Http\Controllers\Web\StaffAuthController;
use App\Http\Controllers\Web\StorefrontController;
use Illuminate\Support\Facades\Route;

// ---------------- Public demo storefront (live stock from the POS) ----------------
Route::get('/', [StorefrontController::class, 'home'])->name('home');
Route::get('/shop', [StorefrontController::class, 'shop'])->name('shop');
Route::get('/shop/item/{product}', [StorefrontController::class, 'item'])->name('shop.item');
Route::get('/media/products/{file}', [InventoryController::class, 'media'])->where('file', '[A-Za-z0-9._-]+')->name('media.product');
Route::get('/media/tenders/{file}', [SettingsController::class, 'tenderQr'])->where('file', '[A-Za-z0-9._-]+')->name('media.tender');

// ---------------- Staff sign-in (same accounts and roles as the Windows POS) ----------------
Route::get('/login', [StaffAuthController::class, 'show'])->name('login');
Route::post('/login', [StaffAuthController::class, 'login'])->middleware('throttle:pos-login')->name('login.attempt');
Route::post('/logout', [StaffAuthController::class, 'logout'])->name('logout');

// ---------------- Back office ----------------
Route::prefix('admin')->name('admin.')->middleware(['auth:staff', 'staff.session'])->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('reports/sales', [ReportController::class, 'sales'])->middleware('pos.can:sales.view')->name('reports.sales');
    Route::get('reports/sales/receipts/{code}', [ReportController::class, 'receipt'])->middleware('pos.can:sales.view')->name('reports.sales.receipt');
    Route::get('reports/sales/export', [ReportController::class, 'salesExport'])->middleware('pos.can:sales.view')->name('reports.sales.export');
    Route::get('reports/inventory', [ReportController::class, 'inventory'])->middleware('pos.can:inventory.view,inventory.edit,stock.adjust')->name('reports.inventory');
    Route::get('reports/inventory/export', [ReportController::class, 'inventoryExport'])->middleware('pos.can:inventory.view,inventory.edit,stock.adjust')->name('reports.inventory.export');
    Route::get('settings', [SettingsController::class, 'index'])->middleware('pos.can:settings.manage,users.manage')->name('settings');
    // Admin only (checked in the controller); throttled because it asks for a password.
    Route::get('settings/data/backup', [SettingsController::class, 'dataBackup'])->name('settings.data.backup');
    Route::post('settings/data/reset', [SettingsController::class, 'dataReset'])->middleware('throttle:5,1')->name('settings.data.reset');
    Route::middleware('pos.can:settings.manage')->group(function () {
        Route::put('settings/store', [SettingsController::class, 'store'])->name('settings.store');
        Route::put('settings/references', [SettingsController::class, 'references'])->name('settings.references');
        Route::put('settings/colors', [SettingsController::class, 'colors'])->name('settings.colors');
        Route::put('settings/checkout', [SettingsController::class, 'checkout'])->name('settings.checkout');
        Route::put('settings/finance', [SettingsController::class, 'finance'])->name('settings.finance');
        Route::post('settings/tenders', [SettingsController::class, 'tenders'])->name('settings.tenders');
    });
    Route::middleware('pos.can:users.manage')->group(function () {
        Route::post('settings/roles', [SettingsController::class, 'role'])->name('settings.roles.create');
        Route::put('settings/roles/{role}', [SettingsController::class, 'role'])->name('settings.roles.update');
        Route::delete('settings/roles/{role}', [SettingsController::class, 'deleteRole'])->name('settings.roles.delete');
        Route::post('settings/staff', [SettingsController::class, 'user'])->name('settings.staff.create');
        Route::put('settings/staff/{staff}', [SettingsController::class, 'user'])->name('settings.staff.update');
    });

    Route::middleware('pos.can:sell')->group(function () {
        Route::get('pos', [PosController::class, 'index'])->name('pos');
        Route::get('pos/search', [PosController::class, 'search'])->name('pos.search');
        Route::get('pos/items', [PosController::class, 'items'])->name('pos.items');
        Route::post('pos/sale', [PosController::class, 'sale'])->name('pos.sale');
        Route::get('pos/sale-status', [PosController::class, 'status'])->name('pos.status');
    });
    Route::get('pos/receipt/{code}', [PosController::class, 'receipt'])->middleware('pos.can:sell,sales.view,refund')->name('pos.receipt');

    Route::get('inventory', [InventoryController::class, 'index'])->middleware('pos.can:inventory.view,inventory.edit,stock.adjust')->name('inventory.index');
    Route::get('inventory/{product}/details', [InventoryController::class, 'details'])->middleware('pos.can:inventory.view,inventory.edit,stock.adjust')->name('inventory.details');
    Route::middleware('pos.can:inventory.edit')->group(function () {
        Route::get('inventory/create', [InventoryController::class, 'create'])->name('inventory.create');
        Route::post('inventory', [InventoryController::class, 'store'])->name('inventory.store');
        Route::get('inventory/{product}/edit', [InventoryController::class, 'edit'])->name('inventory.edit');
        Route::put('inventory/{product}', [InventoryController::class, 'update'])->name('inventory.update');
        Route::delete('inventory/{product}', [InventoryController::class, 'destroy'])->name('inventory.destroy');
    });
    Route::post('inventory/{product}/adjust', [InventoryController::class, 'adjust'])->middleware('pos.can:stock.adjust')->name('inventory.adjust');

    // Financials: Summary | Ledger | Performance (sales.view), adjustments (settings.manage), cancel order (refund).
    Route::middleware('pos.can:sales.view')->group(function () {
        Route::get('financials', [FinanceController::class, 'summary'])->name('finance.summary');
        Route::get('financials/ledger', [FinanceController::class, 'ledger'])->name('finance.ledger');
        Route::get('financials/ledger/export', [FinanceController::class, 'ledgerExport'])->name('finance.ledger.export');
        Route::get('financials/performance', [FinanceController::class, 'performance'])->name('finance.performance');
        Route::get('financials/history', [FinanceController::class, 'history'])->name('finance.history');
        Route::get('reports/financials', [FinanceController::class, 'recap'])->name('reports.financials');
        Route::get('reports/discounts', [FinanceController::class, 'discounts'])->name('reports.discounts');
    });
    Route::middleware('pos.can:settings.manage')->group(function () {
        Route::get('financials/adjustments/{side}/new', [FinanceController::class, 'createAdjustment'])->whereIn('side', ['income', 'expense'])->name('finance.adjustments.create');
        Route::post('financials/adjustments/{side}', [FinanceController::class, 'storeAdjustment'])->whereIn('side', ['income', 'expense'])->name('finance.adjustments.store');
        Route::post('financials/adjustments/{adjustment}/cancel', [FinanceController::class, 'cancelAdjustment'])->whereNumber('adjustment')->name('finance.adjustments.cancel');
        Route::get('financials/adjustments/{adjustment}/edit', [FinanceController::class, 'editAdjustment'])->whereNumber('adjustment')->name('finance.adjustments.edit');
        Route::put('financials/adjustments/{adjustment}', [FinanceController::class, 'updateAdjustment'])->whereNumber('adjustment')->name('finance.adjustments.update');
        Route::delete('financials/adjustments/{adjustment}', [FinanceController::class, 'deleteAdjustment'])->whereNumber('adjustment')->name('finance.adjustments.destroy');
    });
    Route::post('sales/{code}/cancel', [FinanceController::class, 'cancelSale'])->middleware('pos.can:refund')->name('sales.cancel');
    Route::delete('sales/{code}', [FinanceController::class, 'deleteSale'])->middleware('pos.can:settings.manage')->name('sales.destroy');

    // Reports → Products (per-item report, linked from Inventory).
    Route::middleware('pos.can:inventory.view,inventory.edit,stock.adjust,sales.view')->group(function () {
        Route::get('reports/products', [ProductReportController::class, 'index'])->name('reports.products');
        Route::get('reports/products/{product}', [ProductReportController::class, 'show'])->name('reports.product');
    });

    // Parcel tracking: stock sent to external sellers. Viewing needs inventory access; sending moves stock.
    Route::middleware('pos.can:stock.adjust')->group(function () {
        Route::get('parcels/new', [ParcelController::class, 'create'])->name('parcels.create');
        Route::post('parcels', [ParcelController::class, 'store'])->name('parcels.store');
        Route::put('parcels/{parcel}', [ParcelController::class, 'update'])->name('parcels.update');
        Route::post('parcels/{parcel}/returns', [ParcelController::class, 'returns'])->name('parcels.returns');
        Route::post('parcels/{parcel}/cancel', [ParcelController::class, 'cancel'])->name('parcels.cancel');
        Route::get('sellers/new', [SellerController::class, 'create'])->name('sellers.create');
        Route::post('sellers', [SellerController::class, 'store'])->name('sellers.store');
        Route::get('sellers/{seller}/edit', [SellerController::class, 'edit'])->name('sellers.edit');
        Route::put('sellers/{seller}', [SellerController::class, 'update'])->name('sellers.update');
    });
    Route::middleware('pos.can:settings.manage')->group(function () {
        Route::delete('parcels/{code}', [ParcelController::class, 'destroy'])->name('parcels.destroy');
        Route::delete('sellers/{seller}', [SellerController::class, 'destroy'])->whereNumber('seller')->name('sellers.destroy');
    });
    Route::middleware('pos.can:inventory.view,inventory.edit,stock.adjust')->group(function () {
        Route::get('parcels', [ParcelController::class, 'index'])->name('parcels.index');
        Route::get('parcels/{parcel}', [ParcelController::class, 'show'])->name('parcels.show');
        Route::get('sellers', [SellerController::class, 'index'])->name('sellers.index');
        Route::get('sellers/{seller}', [SellerController::class, 'show'])->name('sellers.show');
    });
});
