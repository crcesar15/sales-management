<?php

declare(strict_types=1);

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RequiredPasswordChangeController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CashRegisterShiftController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MeasurementUnitController;
use App\Http\Controllers\OptionValueController;
use App\Http\Controllers\Pos\PosCustomerController;
use App\Http\Controllers\Pos\ProductGalleryController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductMediaController;
use App\Http\Controllers\ProductOptionController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\ProductVariantUnitController;
use App\Http\Controllers\PurchaseOrdersController;
use App\Http\Controllers\ReceptionOrderController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SalesPaymentAnnulmentController;
use App\Http\Controllers\SalesPaymentReplacementController;
use App\Http\Controllers\SalesReceiptDocumentCorrectionController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockAlertController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPreferenceController;
use App\Http\Controllers\VendorsController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    // check if user is logged in
    if (Auth::check()) {
        // user is logged in
        return redirect('/home');
    }

    // user is not logged in
    return Inertia::render('Auth/Login', ['businessName' => Setting::get('business_name', 'My Store')]);
});

// Auth::routes();
// Auth routes
Route::group(['middleware' => ['guest']], function (): void {
    Route::get('/login', function () {
        // check if user is logged in
        if (Auth::check()) {
            // user is logged in
            return redirect('/home');
        }

        // user is not logged in
        return Inertia::render('Auth/Login', ['businessName' => Setting::get('business_name', 'My Store')]);
    })->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('login.store');
    Route::get('password/reset', fn () => Inertia::render('Auth/EmailRequest', [
        'businessName' => Setting::get('business_name', 'My Store'),
    ]))->name('password.reset.request');
    Route::get('password/reset/{token}', function (Request $request) {
        $token = $request->route()?->parameter('token') ?? '';
        $email = $request->query('email', '');

        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $email,
            'businessName' => Setting::get('business_name', 'My Store'),
        ]);
    })->name('password.reset');
    Route::post('password/reset', [ResetPasswordController::class, 'reset'])->name('password.reset.update');
    Route::post('password/email', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');
});

Route::post('logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'account.access'])->withoutMiddleware(HandleInertiaRequests::class)->group(function (): void {
    Route::get('/password/change-required', [RequiredPasswordChangeController::class, 'show'])->name('password.change-required.show');
    Route::patch('/password/change-required', [RequiredPasswordChangeController::class, 'update'])->name('password.change-required.update');
});

Route::group(['middleware' => ['auth', 'account.access', 'password.changed']], function (): void {
    Route::patch('/user/preferences', [UserPreferenceController::class, 'update'])->name('user-preferences.update');

    // Home Routes
    Route::get('/home', [HomeController::class, 'index'])->name('home');

    // POS Routes
    Route::get('/pos', [PosController::class, 'index'])->name('pos');
    Route::get('/pos/product-gallery', [ProductGalleryController::class, 'index'])->name('pos.product-gallery.index');
    Route::get('/pos/sales', [PosController::class, 'salesIndex'])->name('pos.sales.index');
    Route::get('/pos/sales/completed', [PosController::class, 'completed'])->name('pos.sales.completed');
    Route::post('/pos/sales', [PosController::class, 'store'])->name('pos.sales.store');
    Route::get('/pos/sales/{salesOrder}', [PosController::class, 'salesShow'])->name('pos.sales.show');
    Route::get('/pos/sales/{salesOrder}/receipts/{receipt}/proof', [PosController::class, 'downloadReceiptProof'])
        ->whereNumber('receipt')->name('pos.sales.receipts.proof');
    Route::get('/pos/sales/{salesOrder}/edit', [PosController::class, 'edit'])->name('pos.sales.edit');
    Route::put('/pos/sales/{salesOrder}', [PosController::class, 'update'])->name('pos.sales.update');
    Route::get('/pos/sales/{salesOrder}/payment', [PosController::class, 'payment'])->name('pos.sales.payment');
    Route::post('/pos/sales/{salesOrder}/complete', [PosController::class, 'complete'])->name('pos.sales.complete');
    Route::delete('/pos/sales/{salesOrder}', [PosController::class, 'discard'])->name('pos.sales.discard');
    Route::get('/pos/customers', [PosCustomerController::class, 'index'])->name('pos.customers.index');
    Route::get('/pos/customers/create', [PosCustomerController::class, 'create'])->name('pos.customers.create');
    Route::post('/pos/customers', [PosCustomerController::class, 'store'])->name('pos.customers.store');
    Route::get('/pos/customers/{customer}/edit', [PosCustomerController::class, 'edit'])->name('pos.customers.edit');
    Route::put('/pos/customers/{customer}', [PosCustomerController::class, 'update'])->name('pos.customers.update');
    Route::delete('/pos/customers/{customer}', [PosCustomerController::class, 'destroy'])->name('pos.customers.destroy');

    // Cash Register Routes
    Route::get('/cash-registers', [CashRegisterController::class, 'index'])->name('cash-registers');
    Route::get('/cash-registers/create', [CashRegisterController::class, 'create'])->name('cash-registers.create');
    Route::post('/cash-registers', [CashRegisterController::class, 'store'])->name('cash-registers.store');
    Route::get('/cash-registers/{cashRegister}/edit', [CashRegisterController::class, 'edit'])->name('cash-registers.edit');
    Route::put('/cash-registers/{cashRegister}', [CashRegisterController::class, 'update'])->name('cash-registers.update');
    Route::delete('/cash-registers/{cashRegister}', [CashRegisterController::class, 'destroy'])->name('cash-registers.destroy');

    // Shift Routes
    Route::get('/shifts', [CashRegisterShiftController::class, 'index'])->name('shifts');
    Route::post('/shifts/open', [CashRegisterShiftController::class, 'openShift'])->name('shifts.open');
    Route::get('/shifts/current-close', [CashRegisterShiftController::class, 'currentClose'])->name('shifts.current-close');
    Route::post('/shifts/{shift}/closing-summary', [CashRegisterShiftController::class, 'closingSummary'])->name('shifts.closing-summary');
    Route::patch('/shifts/{shift}/close', [CashRegisterShiftController::class, 'closeShift'])->name('shifts.close');
    Route::patch('/shifts/{shift}/force-close', [CashRegisterShiftController::class, 'forceCloseShift'])->name('shifts.force-close');
    Route::get('/shifts/{shift}', [CashRegisterShiftController::class, 'show'])->name('shifts.show');
    Route::post('/shifts/{shift}/movements', [CashRegisterShiftController::class, 'addMovement'])->name('shifts.movements.store');
    Route::post('/shifts/{shift}/corrections', [CashRegisterShiftController::class, 'storeCorrection'])->name('shifts.corrections.store');

    // Products Routes
    Route::post('/products/media/pending', [ProductMediaController::class, 'store'])->name('products.media.store');
    Route::delete('/products/media/pending/{pendingMediaUpload}', [ProductMediaController::class, 'destroy'])->name('products.media.destroy');
    Route::get('/products', [ProductController::class, 'index'])->name('products');
    Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    Route::put('/products/{id}/restore', [ProductController::class, 'restore'])->name('products.restore')->withTrashed();

    // Product Options & Variants
    Route::post('/products/{product}/options', [ProductOptionController::class, 'store'])->name('option.store');
    Route::put('/products/{product}/options/{option}', [ProductOptionController::class, 'update'])->name('option.update');
    Route::delete('/products/{product}/options/{option}', [ProductOptionController::class, 'destroy'])->name('option.destroy');
    Route::post('/products/{product}/options/{option}/values', [OptionValueController::class, 'store'])->scopeBindings()->name('value.store');
    Route::delete('/products/{product}/options/{option}/values/{value}', [OptionValueController::class, 'destroy'])->scopeBindings()->name('value.destroy');
    Route::post('/products/{product}/variants/generate', [ProductVariantController::class, 'generate'])->name('variant.generate');
    Route::post('/products/{product}/variants', [ProductVariantController::class, 'store'])->name('variant.store');

    // Product Variant Units
    Route::scopeBindings()->group(function (): void {
        Route::delete('/products/{product}/variants/{variant}', [ProductVariantController::class, 'destroy'])->name('variant.destroy');
        Route::put('/products/{product}/variants/{variant}/images', [ProductVariantController::class, 'syncImages'])->name('variant.images.sync');
        Route::post('/products/{product}/variants/{variant}/units', [ProductVariantUnitController::class, 'store'])->name('variant.units.store');
        Route::put('/products/{product}/variants/{variant}/units/{unit}', [ProductVariantUnitController::class, 'update'])->name('variant.units.update');
        Route::delete('/products/{product}/variants/{variant}/units/{unit}', [ProductVariantUnitController::class, 'destroy'])->name('variant.units.destroy');
    });

    Route::get('/gallery', fn () => Inertia::render('Gallery/Index'))->name('gallery');

    // Inventory Routes
    Route::post('/inventory/pricing/preview', [App\Http\Controllers\InventoryPricingController::class, 'preview'])->name('inventory.pricing.preview');
    Route::put('/inventory/variants/{variant}/pricing-reference', [App\Http\Controllers\InventoryPricingController::class, 'update'])->name('inventory.pricing-reference.update');
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.variants');
    Route::get('/inventory/variants/{variant}', [InventoryController::class, 'show'])->name('inventory.variants.show');
    Route::put('/inventory/variants/{variant}', [InventoryController::class, 'update'])->name('inventory.variant.update');
    Route::put('/inventory/variants/{variant}/locations', [InventoryController::class, 'updateLocations'])->name('inventory.variants.locations.update');

    // Stock Alert Routes
    Route::get('/inventory/alerts', [StockAlertController::class, 'index'])->name('inventory.alerts');

    // Batch Routes
    Route::get('/batches', [BatchController::class, 'index'])->name('batches');
    Route::get('/batches/{batch}', [BatchController::class, 'show'])->name('batches.show');
    Route::put('/batches/{batch}', [BatchController::class, 'update'])->name('batches.update');
    Route::patch('/batches/{batch}/close', [BatchController::class, 'close'])->name('batches.close');

    // Stock Transfer Routes
    Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers');
    Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('stock-transfers.create');
    Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
    Route::get('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])->name('stock-transfers.show');
    Route::patch('/stock-transfers/{stockTransfer}/status', [StockTransferController::class, 'updateStatus'])->name('stock-transfers.update-status');
    Route::patch('/stock-transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->name('stock-transfers.cancel');

    // Stock Adjustments Routes
    Route::get('/stock-adjustments', [StockAdjustmentController::class, 'index'])->name('stock-adjustments');
    Route::get('/stock-adjustments/create', [StockAdjustmentController::class, 'create'])->name('stock-adjustments.create');
    Route::post('/stock-adjustments', [StockAdjustmentController::class, 'store'])->name('stock-adjustments.store');
    Route::patch('/stock-adjustments/stores/{store}/finalize-opening-inventory', [StockAdjustmentController::class, 'finalizeOpeningInventory'])
        ->name('stock-adjustments.finalize-opening-inventory');
    Route::get('/stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'show'])->name('stock-adjustments.show');

    // Category Routes
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::put('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore')->withTrashed();

    // Brand Routes
    Route::get('/brands', [BrandController::class, 'index'])->name('brands');
    Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
    Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
    Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');
    Route::put('/brands/{brand}/restore', [BrandController::class, 'restore'])->name('brands.restore')->withTrashed();

    // Measurement Unit Routes
    Route::get('/measurement-units', [MeasurementUnitController::class, 'index'])->name('measurement-units');
    Route::post('/measurement-units', [MeasurementUnitController::class, 'store'])->name('measurement-units.store');
    Route::put('/measurement-units/{measurementUnit}', [MeasurementUnitController::class, 'update'])->name('measurement-units.update');
    Route::delete('/measurement-units/{measurementUnit}', [MeasurementUnitController::class, 'destroy'])->name('measurement-units.destroy');
    Route::put('/measurement-units/{measurementUnit}/restore', [MeasurementUnitController::class, 'restore'])->name('measurement-units.restore')->withTrashed();

    // Role routes
    Route::get('/roles', [RoleController::class, 'index'])->name('roles');
    Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

    // User Routes
    Route::get('/users', [UserController::class, 'index'])->name('users');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::put('/users/{user}/restore', [UserController::class, 'restore'])->name('users.restore')->withTrashed();

    // Store Routes
    Route::get('/stores', [StoreController::class, 'index'])->name('stores');
    Route::get('/stores/create', [StoreController::class, 'create'])->name('stores.create');
    Route::post('/stores', [StoreController::class, 'store'])->name('stores.store');
    Route::get('/stores/{store}/edit', [StoreController::class, 'edit'])->name('stores.edit');
    Route::put('/stores/{store}', [StoreController::class, 'update'])->name('stores.update');
    Route::delete('/stores/{store}', [StoreController::class, 'destroy'])->name('stores.destroy');
    Route::put('/stores/{store}/restore', [StoreController::class, 'restore'])->name('stores.restore')->withTrashed();
    Route::patch('/stores/{store}/status', [StoreController::class, 'updateStatus'])->name('stores.status');

    // Vendors Routes
    Route::get('/vendors', [VendorsController::class, 'index'])->name('vendors');
    Route::get('/vendors/create', [VendorsController::class, 'create'])->name('vendors.create');
    Route::post('/vendors', [VendorsController::class, 'store'])->name('vendors.store');
    Route::get('/vendors/{vendor}/edit', [VendorsController::class, 'edit'])->name('vendors.edit');
    Route::put('/vendors/{vendor}', [VendorsController::class, 'update'])->name('vendors.update');
    Route::delete('/vendors/{vendor}', [VendorsController::class, 'destroy'])->name('vendors.destroy');
    Route::get('/vendors/{vendor}/products', fn ($vendor) => redirect()->route('vendors.catalog', $vendor))->name('vendors.products');

    // Vendor Catalog Routes
    Route::get('/vendors/{vendor}/catalog', [CatalogController::class, 'vendorIndex'])->name('vendors.catalog');
    Route::get('/vendors/{vendor}/catalog/create', [CatalogController::class, 'vendorCreate'])->name('vendors.catalog.create');
    Route::post('/vendors/{vendor}/catalog', [CatalogController::class, 'vendorStore'])->name('vendors.catalog.store');
    Route::get('/vendors/{vendor}/catalog/{catalog}/edit', [CatalogController::class, 'vendorEdit'])->name('vendors.catalog.edit');
    Route::put('/vendors/{vendor}/catalog/{catalog}', [CatalogController::class, 'vendorUpdate'])->name('vendors.catalog.update');
    Route::delete('/vendors/{vendor}/catalog/{catalog}', [CatalogController::class, 'vendorDestroy'])->name('vendors.catalog.destroy');

    // Catalog Routes
    Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog');
    Route::get('/catalog/{productVariant}', [CatalogController::class, 'show'])->name('catalog.show');

    // Purchase Orders Routes
    Route::get('/purchase-orders', [PurchaseOrdersController::class, 'index'])->name('purchase-orders');
    Route::get('/purchase-orders/create', [PurchaseOrdersController::class, 'create'])->name('purchase-orders.create');
    Route::post('/purchase-orders', [PurchaseOrdersController::class, 'store'])->name('purchase-orders.store');
    Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrdersController::class, 'show'])->name('purchase-orders.show');
    Route::get('/purchase-orders/{purchaseOrder}/edit', [PurchaseOrdersController::class, 'edit'])->name('purchase-orders.edit');
    Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrdersController::class, 'update'])->name('purchase-orders.update');
    Route::patch('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrdersController::class, 'approve'])->name('purchase-orders.approve');
    Route::patch('/purchase-orders/{purchaseOrder}/close', [PurchaseOrdersController::class, 'close'])->name('purchase-orders.close');
    Route::patch('/purchase-orders/{purchaseOrder}/pay', [PurchaseOrdersController::class, 'pay'])->name('purchase-orders.pay');
    Route::patch('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrdersController::class, 'cancel'])->name('purchase-orders.cancel');

    // Reception Orders Routes
    Route::get('/reception-orders', [ReceptionOrderController::class, 'index'])->name('reception-orders');
    Route::get('/reception-orders/create', [ReceptionOrderController::class, 'create'])->name('reception-orders.create');
    Route::post('/reception-orders', [ReceptionOrderController::class, 'store'])->name('reception-orders.store');
    Route::get('/reception-orders/{receptionOrder}', [ReceptionOrderController::class, 'show'])->name('reception-orders.show');
    Route::get('/reception-orders/{receptionOrder}/edit', [ReceptionOrderController::class, 'edit'])->name('reception-orders.edit');
    Route::put('/reception-orders/{receptionOrder}', [ReceptionOrderController::class, 'update'])->name('reception-orders.update');
    Route::patch('/reception-orders/{receptionOrder}/complete', [ReceptionOrderController::class, 'complete'])->name('reception-orders.complete');
    Route::patch('/reception-orders/{receptionOrder}/cancel', [ReceptionOrderController::class, 'cancel'])->name('reception-orders.cancel');

    // Customer Routes
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

    // Sales Orders Routes
    Route::get('/sales-orders', [SalesOrderController::class, 'index'])->name('sales-orders');
    Route::get('/sales-orders/create', [SalesOrderController::class, 'create'])->name('sales-orders.create');
    Route::post('/sales-orders', [SalesOrderController::class, 'store'])->name('sales-orders.store');
    Route::patch('/sales-orders/{salesOrder}/validate', [SalesOrderController::class, 'validateOrder'])->name('sales-orders.validate');
    Route::patch('/sales-orders/{salesOrder}/reopen', [SalesOrderController::class, 'reopen'])->name('sales-orders.reopen');
    Route::patch('/sales-orders/{salesOrder}/fulfill', [SalesOrderController::class, 'fulfill'])->name('sales-orders.fulfill');
    Route::post('/sales-orders/{salesOrder}/pay', [SalesOrderController::class, 'pay'])->name('sales-orders.pay');
    Route::get('/sales-orders/{salesOrder}/receipts/{receipt}/proof', [SalesOrderController::class, 'downloadReceiptProof'])
        ->whereNumber('receipt')->name('sales-orders.receipts.proof');
    Route::scopeBindings()->prefix('sales-orders/{salesOrder}/receipts/{receipt}/document-corrections')
        ->name('sales-orders.receipts.document-corrections.')->where(['salesOrder' => '[0-9]+', 'receipt' => '[0-9]+'])->group(function (): void {
            Route::post('/', [SalesReceiptDocumentCorrectionController::class, 'store'])->name('store');
            Route::get('/{documentCorrection}/proof', [SalesReceiptDocumentCorrectionController::class, 'proof'])
                ->whereNumber('documentCorrection')->name('proof');
        });
    Route::post('/sales-orders/{salesOrder}/payments/{payment}/annulment', [SalesPaymentAnnulmentController::class, 'store'])
        ->whereNumber(['salesOrder', 'payment'])->name('sales-orders.payments.annulment.store');
    Route::post('/sales-orders/{salesOrder}/payments/{payment}/replacement', [SalesPaymentReplacementController::class, 'store'])
        ->scopeBindings()->whereNumber(['salesOrder', 'payment'])->name('sales-orders.payments.replacement.store');
    Route::post('/sales-orders/{salesOrder}/payments/{receipt}/reassignment', [SalesOrderController::class, 'reassignReceipt'])
        ->whereNumber('receipt')->name('sales-orders.receipts.reassign');
    Route::post('/sales-orders/{salesOrder}/payments/{receipt}/reassignment/open', [SalesOrderController::class, 'reassignOpenReceipt'])
        ->whereNumber(['salesOrder', 'receipt'])->name('sales-orders.payments.reassignment.open');
    Route::patch('/sales-orders/{salesOrder}/cancel', [SalesOrderController::class, 'cancel'])->name('sales-orders.cancel');
    Route::patch('/sales-orders/{salesOrder}/exceptional-cancel', [SalesOrderController::class, 'exceptionalCancel'])->name('sales-orders.exceptional-cancel');
    Route::get('/sales-orders/{salesOrder}', [SalesOrderController::class, 'show'])->name('sales-orders.show');
    Route::get('/sales-orders/{salesOrder}/edit', [SalesOrderController::class, 'edit'])->name('sales-orders.edit');
    Route::put('/sales-orders/{salesOrder}', [SalesOrderController::class, 'update'])->name('sales-orders.update');

    // Settings
    Route::get('/settings', [SettingController::class, 'index'])->name('settings');
    Route::put('/settings/general', [SettingController::class, 'updateGeneral'])->name('settings.general.update');
    Route::put('/settings/tax', [SettingController::class, 'updateTax'])->name('settings.tax.update');
    Route::put('/settings/finance', [SettingController::class, 'updateFinance'])->name('settings.finance.update');

    // Activity Logs
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs');
});
