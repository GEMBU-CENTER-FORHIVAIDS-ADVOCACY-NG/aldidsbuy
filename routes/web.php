<?php

use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationOtpController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Phase8Controller;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\Webhooks\TermiiWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Public landing page — guests see AldidsBuy marketing with login/register CTAs.
Route::get('/', LandingController::class)->name('home');

// Provider delivery-status webhooks (no auth; provider signatures verified where supported).
Route::post('/webhooks/termii', TermiiWebhookController::class)
    ->name('webhooks.termii')->middleware('throttle:120,1');
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])
    ->name('webhooks.whatsapp')->middleware('throttle:120,1');

// Login / register / logout / password reset / email verification / 2FA / passkeys
// are provided by Laravel Fortify (see FortifyServiceProvider + config/fortify.php),
// following the official React starter kit.

// OTP email verification (the emailed link flow from Fortify is replaced by codes).
Route::middleware('auth')->group(function () {
    Route::post('/email/verify-otp', [EmailVerificationOtpController::class, 'verify'])
        ->name('verification.otp.verify')->middleware('throttle:6,1');
    Route::post('/email/resend-otp', [EmailVerificationOtpController::class, 'resend'])
        ->name('verification.otp.resend')->middleware('throttle:6,1');
});

Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.accept.show');
Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Shops (teams)
    Route::post('/shops/switch', [ShopController::class, 'switchShop'])->name('shops.switch');
    Route::post('/shops', [ShopController::class, 'create'])->name('shops.store');
    Route::get('/shops/settings', [ShopController::class, 'settings'])->name('shops.settings');
    Route::put('/shops/settings', [ShopController::class, 'update'])->name('shops.update');
    Route::delete('/shops', [ShopController::class, 'delete'])->name('shops.destroy');
    Route::post('/shops/invitations', [ShopController::class, 'invite'])->name('shops.invite');
    Route::delete('/shops/invitations/{invitation}', [ShopController::class, 'revokeInvitation'])->name('shops.invitations.revoke');
    Route::put('/shops/members/{member}/role', [ShopController::class, 'updateMemberRole'])->name('shops.members.role');
    Route::delete('/shops/members/{member}', [ShopController::class, 'removeMember'])->name('shops.members.remove');

    // Catalog
    Route::get('/products/search', [ProductController::class, 'search'])->name('products.search');
    Route::get('/products/generate', [ProductController::class, 'generateBarcode'])->name('products.generate');
    Route::get('/products/import', [ProductController::class, 'importPage'])->name('products.import');
    Route::get('/products/import/status', [ProductController::class, 'importStatus'])->name('products.import.status');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import.store');
    Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
    Route::get('/products/sample.csv', [ProductController::class, 'sampleCsv'])->name('products.sample');
    Route::resource('products', ProductController::class)->except(['show']);

    Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
    Route::post('/catalog/categories', [CatalogController::class, 'storeCategory'])->name('catalog.categories.store');
    Route::delete('/catalog/categories/{category}', [CatalogController::class, 'destroyCategory'])->name('catalog.categories.destroy');
    Route::post('/catalog/brands', [CatalogController::class, 'storeBrand'])->name('catalog.brands.store');
    Route::delete('/catalog/brands/{brand}', [CatalogController::class, 'destroyBrand'])->name('catalog.brands.destroy');
    Route::post('/catalog/units', [CatalogController::class, 'storeUnit'])->name('catalog.units.store');
    Route::delete('/catalog/units/{unit}', [CatalogController::class, 'destroyUnit'])->name('catalog.units.destroy');

    // Inventory
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/inventory/products/{product}', [InventoryController::class, 'history'])->name('inventory.history');
    Route::get('/inventory/adjustments', [InventoryController::class, 'adjustments'])->name('inventory.adjustments');
    Route::post('/inventory/adjustments', [InventoryController::class, 'storeAdjustment'])->name('inventory.adjustments.store');
    Route::get('/inventory/purchases', [InventoryController::class, 'purchases'])->name('inventory.purchases');
    Route::post('/inventory/purchases', [InventoryController::class, 'storePurchase'])->name('inventory.purchases.store');
    Route::post('/inventory/purchases/{order}/ordered', [InventoryController::class, 'markOrdered'])->name('inventory.purchases.ordered');
    Route::post('/inventory/purchases/{order}/cancel', [InventoryController::class, 'cancelPurchase'])->name('inventory.purchases.cancel');
    Route::post('/inventory/purchases/{order}/receive', [InventoryController::class, 'receivePurchase'])->name('inventory.purchases.receive');
    Route::get('/inventory/purchases/{order}/print', [InventoryController::class, 'printPurchase'])->name('inventory.purchases.print');
    Route::get('/inventory/transfers', [InventoryController::class, 'transfers'])->name('inventory.transfers');
    Route::post('/inventory/transfers', [InventoryController::class, 'storeTransfer'])->name('inventory.transfers.store');
    Route::post('/inventory/transfers/{transfer}/dispatch', [InventoryController::class, 'dispatchTransfer'])->name('inventory.transfers.dispatch');
    Route::post('/inventory/transfers/{transfer}/receive', [InventoryController::class, 'receiveTransfer'])->name('inventory.transfers.receive');
    Route::get('/inventory/stock-takes', [InventoryController::class, 'stockTakes'])->name('inventory.stock-takes');
    Route::post('/inventory/stock-takes', [InventoryController::class, 'storeStockTake'])->name('inventory.stock-takes.store');
    Route::put('/inventory/stock-takes/{take}', [InventoryController::class, 'updateStockTake'])->name('inventory.stock-takes.update');
    Route::post('/inventory/stock-takes/{take}/approve', [InventoryController::class, 'approveStockTake'])->name('inventory.stock-takes.approve');
    Route::get('/inventory/batches', [InventoryController::class, 'batches'])->name('inventory.batches');
    Route::post('/inventory/batches', [InventoryController::class, 'storeBatch'])->name('inventory.batches.store');

    Route::resource('suppliers', SupplierController::class);

    // Customers & wallet
    Route::get('/customers/debtors', [CustomerController::class, 'debtors'])->name('customers.debtors');
    Route::get('/customers/reminders/status', [CustomerController::class, 'reminderStatuses'])->name('customers.reminders.status');
    Route::post('/customers/reminders', [Phase8Controller::class, 'sendBulkReminders'])->name('customers.reminders.bulk');
    Route::get('/customers/{customer}/message-status', [CustomerController::class, 'messageStatus'])->name('customers.message-status');
    Route::resource('customers', CustomerController::class)->except(['create', 'edit']);
    Route::post('/customers/{customer}/wallet/top-up', [CustomerController::class, 'topUp'])->name('customers.wallet.top-up');
    Route::post('/customers/{customer}/wallet/repay', [CustomerController::class, 'repay'])->name('customers.wallet.repay');
    Route::post('/customers/{customer}/wallet/adjust', [CustomerController::class, 'adjust'])->name('customers.wallet.adjust');
    Route::post('/customers/{customer}/reminder', [CustomerController::class, 'sendReminder'])->name('customers.reminder');

    // POS & sales
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::get('/pos/hardware', [PosController::class, 'hardware'])->name('pos.hardware');
    Route::post('/pos/drawer-opened', [PosController::class, 'drawerOpened'])->name('pos.drawer');
    Route::post('/pos/sales', [PosController::class, 'checkout'])->name('pos.checkout');
    Route::post('/pos/hold', [PosController::class, 'hold'])->name('pos.hold');
    Route::post('/pos/sales/{sale}/resume', [PosController::class, 'resume'])->name('pos.resume');
    Route::post('/pos/sales/{sale}/discard', [PosController::class, 'discardHeld'])->name('pos.discard');
    Route::get('/sales', [PosController::class, 'salesIndex'])->name('sales.index');
    Route::get('/sales/{sale}', [PosController::class, 'saleShow'])->name('sales.show');
    Route::post('/sales/{sale}/void', [PosController::class, 'voidSale'])->name('sales.void');
    Route::post('/sales/{sale}/return', [PosController::class, 'returnSale'])->name('sales.return');
    Route::post('/sales/{sale}/send-receipt', [PosController::class, 'sendReceipt'])->name('sales.send-receipt');
    Route::get('/sales/{sale}/receipt-status', [PosController::class, 'receiptStatus'])->name('sales.receipt-status');

    // Shifts
    Route::get('/shifts', [PosController::class, 'shifts'])->name('shifts.index');
    Route::post('/shifts/open', [PosController::class, 'openShift'])->name('shifts.open');
    Route::post('/shifts/{shift}/close', [PosController::class, 'closeShift'])->name('shifts.close');
    Route::post('/shifts/expenses', [PosController::class, 'storeExpense'])->name('shifts.expenses.store');

    // Reports
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export/{type}', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/export/{type}/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');

    // Phase 8
    Route::get('/payables', [Phase8Controller::class, 'payables'])->name('payables.index');
    Route::post('/payables/payments', [Phase8Controller::class, 'recordSupplierPayment'])->name('payables.payments.store');
    Route::post('/payables/credit-notes', [Phase8Controller::class, 'creditNote'])->name('payables.credit-notes.store');
    Route::get('/payables/suppliers/{supplier}/statement', [Phase8Controller::class, 'supplierStatement'])->name('payables.statement');
    Route::get('/labels', [Phase8Controller::class, 'labels'])->name('labels.index');
    Route::get('/messages', [Phase8Controller::class, 'messages'])->name('messages.index');
    Route::get('/messages/status', [Phase8Controller::class, 'messagesStatus'])->name('messages.status');
    Route::post('/messages/templates', [Phase8Controller::class, 'storeTemplate'])->name('messages.templates.store');
    Route::post('/messages/{log}/retry', [Phase8Controller::class, 'retryMessage'])->name('messages.retry');
    Route::get('/currencies', [Phase8Controller::class, 'currencies'])->name('currencies.index');
    Route::post('/currencies', [Phase8Controller::class, 'storeCurrency'])->name('currencies.store');
    Route::post('/currencies/rates', [Phase8Controller::class, 'storeRate'])->name('currencies.rates.store');
    Route::get('/audit', [Phase8Controller::class, 'audit'])->name('audit.index');

    // Queue monitor (React polls /queues/status)
    Route::get('/queues', [QueueController::class, 'index'])->name('queues.index');
    Route::get('/queues/status', [QueueController::class, 'status'])->name('queues.status');
    Route::post('/queues/failed/{uuid}/retry', [QueueController::class, 'retryFailed'])->name('queues.failed.retry');
    Route::delete('/queues/failed/{uuid}', [QueueController::class, 'forgetFailed'])->name('queues.failed.forget');
});

// Starter-kit account settings: profile, security (password + 2FA + passkeys), appearance.
require __DIR__.'/settings.php';
