<?php

use App\Modules\Shop\Http\Controllers\AddressController;
use App\Modules\Shop\Http\Controllers\AdminOrderController;
use App\Modules\Shop\Http\Controllers\CatalogController;
use App\Modules\Shop\Http\Controllers\InventoryController;
use App\Modules\Shop\Http\Controllers\OrderController;
use App\Modules\Shop\Http\Controllers\PurchasingController;
use App\Modules\Shop\Http\Controllers\SaleController;
use App\Modules\Shop\Http\Controllers\ShopReportController;
use App\Modules\Shop\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

/*
| F15 — the internal shop. Admin only; everything lives under /api/v1/shop.
| Money-moving endpoints require an Idempotency-Key header.
*/

Route::middleware(['auth:sanctum', 'active', 'role:admin'])->prefix('shop')->name('shop.')->group(function () {
    // 17.1 Settings, categories, products, variants
    Route::get('settings', [CatalogController::class, 'settings'])->name('settings');
    Route::put('settings', [CatalogController::class, 'updateSettings'])->name('settings.update');

    Route::get('categories', [CatalogController::class, 'categories'])->name('categories.index');
    Route::post('categories', [CatalogController::class, 'storeCategory'])->name('categories.store');
    Route::put('categories/{category}', [CatalogController::class, 'updateCategory'])->whereNumber('category')->name('categories.update');

    Route::get('products', [CatalogController::class, 'products'])->name('products.index');
    Route::post('products', [CatalogController::class, 'storeProduct'])->name('products.store');
    Route::get('products/{product}', [CatalogController::class, 'showProduct'])->whereNumber('product')->name('products.show');
    Route::put('products/{product}', [CatalogController::class, 'updateProduct'])->whereNumber('product')->name('products.update');
    Route::post('products/{product}/image', [CatalogController::class, 'productImage'])->whereNumber('product')->name('products.image');
    Route::post('products/{product}/variants', [CatalogController::class, 'storeVariant'])->whereNumber('product')->name('variants.store');

    Route::get('variants/search', [CatalogController::class, 'searchVariants'])->name('variants.search');
    Route::get('variants/by-barcode/{code}', [CatalogController::class, 'byBarcode'])->where('code', '[^/]+')->name('variants.by-barcode');
    Route::put('variants/{variant}', [CatalogController::class, 'updateVariant'])->whereNumber('variant')->name('variants.update');
    Route::patch('variants/{variant}/active', [CatalogController::class, 'setVariantActive'])->whereNumber('variant')->name('variants.active');

    // 17.2 Inventory and stocktakes
    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('inventory/defective', [InventoryController::class, 'defective'])->name('inventory.defective');
    Route::post('inventory/write-off', [InventoryController::class, 'writeOff'])->name('inventory.write-off');
    Route::get('movements', [InventoryController::class, 'movements'])->name('movements.index');

    Route::get('stocktakes', [InventoryController::class, 'stocktakes'])->name('stocktakes.index');
    Route::post('stocktakes', [InventoryController::class, 'startStocktake'])->name('stocktakes.store');
    Route::prefix('stocktakes/{stocktake}')->whereNumber('stocktake')->name('stocktakes.')->group(function () {
        Route::get('/', [InventoryController::class, 'showStocktake'])->name('show');
        Route::put('lines/{variant}', [InventoryController::class, 'countLine'])->whereNumber('variant')->name('lines.update');
        Route::post('post', [InventoryController::class, 'postStocktake'])->name('post');
        Route::post('cancel', [InventoryController::class, 'cancelStocktake'])->name('cancel');
    });

    // 17.3 Suppliers, purchases, payments
    Route::get('suppliers', [PurchasingController::class, 'suppliers'])->name('suppliers.index');
    Route::post('suppliers', [PurchasingController::class, 'storeSupplier'])->name('suppliers.store');
    Route::put('suppliers/{supplier}', [PurchasingController::class, 'updateSupplier'])->whereNumber('supplier')->name('suppliers.update');
    Route::get('suppliers/{supplier}/statement', [PurchasingController::class, 'statement'])->whereNumber('supplier')->name('suppliers.statement');
    Route::post('suppliers/{supplier}/opening', [PurchasingController::class, 'opening'])->whereNumber('supplier')->name('suppliers.opening');

    Route::get('purchases', [PurchasingController::class, 'purchases'])->name('purchases.index');
    Route::post('purchases', [PurchasingController::class, 'storePurchase'])->middleware('idempotent')->name('purchases.store');
    Route::get('purchases/{purchase}', [PurchasingController::class, 'showPurchase'])->whereNumber('purchase')->name('purchases.show');
    Route::post('purchases/{purchase}/receive', [PurchasingController::class, 'receive'])->whereNumber('purchase')->middleware('idempotent')->name('purchases.receive');
    Route::post('purchases/{purchase}/cancel', [PurchasingController::class, 'cancelPurchase'])->whereNumber('purchase')->name('purchases.cancel');
    Route::get('receipts', [PurchasingController::class, 'receipts'])->name('receipts.index');

    Route::get('supplier-payments', [PurchasingController::class, 'payments'])->name('supplier-payments.index');
    Route::post('supplier-payments', [PurchasingController::class, 'pay'])->middleware('idempotent')->name('supplier-payments.store');

    // 17.4 Sales and returns
    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('sales', [SaleController::class, 'store'])->middleware('idempotent')->name('sales.store');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('sales.show');
    Route::post('sales/{sale}/void', [SaleController::class, 'void'])->whereNumber('sale')->name('sales.void');
    Route::post('sales/{sale}/returns', [SaleController::class, 'storeReturn'])->whereNumber('sale')->middleware('idempotent')->name('sales.returns.store');
    Route::get('returns', [SaleController::class, 'returns'])->name('returns.index');

    // F17 — dashboard, reports (?format=csv), stock check, audit trail
    Route::get('dashboard', [ShopReportController::class, 'dashboard'])->name('dashboard');
    Route::get('reports/sales', [ShopReportController::class, 'sales'])->name('reports.sales');
    Route::get('reports/profit', [ShopReportController::class, 'profit'])->name('reports.profit');
    Route::get('reports/top-products', [ShopReportController::class, 'topProducts'])->name('reports.top-products');
    Route::get('reports/stock-valuation', [ShopReportController::class, 'stockValuation'])->name('reports.stock-valuation');
    Route::get('reports/suppliers', [ShopReportController::class, 'suppliers'])->name('reports.suppliers');
    Route::get('verify', [ShopReportController::class, 'verify'])->name('verify');
    Route::get('audit', [ShopReportController::class, 'audit'])->name('audit');
});

/*
| F14 — the customer store. Browsing and checking a cart are public (G);
| orders and addresses belong to the signed-in user (U, any role).
*/

Route::prefix('store')->name('store.')->group(function () {
    Route::get('categories', [StoreController::class, 'categories'])->name('categories');
    Route::get('products', [StoreController::class, 'products'])->name('products.index');
    Route::get('products/{product}', [StoreController::class, 'product'])->whereNumber('product')->name('products.show');
    Route::post('cart/validate', [StoreController::class, 'validateCart'])->name('cart.validate');
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->middleware('idempotent')->name('orders.store');
    Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');

    Route::get('addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::post('addresses', [AddressController::class, 'store'])->name('addresses.store');
    Route::put('addresses/{address}', [AddressController::class, 'update'])->whereNumber('address')->name('addresses.update');
    Route::delete('addresses/{address}', [AddressController::class, 'destroy'])->whereNumber('address')->name('addresses.destroy');
});

/*
| F16 — the admin processes store orders. Delivering creates the sale, so it needs an Idempotency-Key.
*/

Route::middleware(['auth:sanctum', 'active', 'role:admin'])->prefix('admin/orders')->name('admin.orders.')->group(function () {
    Route::get('/', [AdminOrderController::class, 'index'])->name('index');
    Route::prefix('{order}')->whereNumber('order')->group(function () {
        Route::get('/', [AdminOrderController::class, 'show'])->name('show');
        Route::post('confirm', [AdminOrderController::class, 'confirm'])->name('confirm');
        Route::post('ready', [AdminOrderController::class, 'ready'])->name('ready');
        Route::post('deliver', [AdminOrderController::class, 'deliver'])->middleware('idempotent')->name('deliver');
        Route::post('cancel', [AdminOrderController::class, 'cancel'])->name('cancel');
    });
});
