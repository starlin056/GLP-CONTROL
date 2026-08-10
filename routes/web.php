<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ForcedPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\CashShiftController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispenserController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceControlController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\Master\CompanyController as MasterCompanyController;
use App\Http\Controllers\Master\CommercialPlanController as MasterCommercialPlanController;
use App\Http\Controllers\Master\AuditLogController as MasterAuditLogController;
use App\Http\Controllers\Master\DashboardController as MasterDashboardController;
use App\Http\Controllers\Master\LicenseController as MasterLicenseController;
use App\Http\Controllers\Master\RoleController as MasterRoleController;
use App\Http\Controllers\Master\UserController as MasterUserController;
use App\Http\Controllers\Master\PaymentController as MasterPaymentController;
use App\Http\Controllers\Master\PaymentSettingController as MasterPaymentSettingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SystemUpdatesController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');
Route::get('/politica-de-seguridad', [LegalController::class, 'security'])->name('legal.security');
Route::get('/politica-de-privacidad', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/terminos-y-condiciones', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/checkout/{commercialPlan:code}', [CheckoutController::class, 'create'])->name('checkout.create');
Route::post('/checkout/{commercialPlan:code}', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
Route::get('/checkout/status/{checkoutOrder:uuid}', [CheckoutController::class, 'show'])->middleware('throttle:checkout')->name('checkout.show');
Route::post('/checkout/status/{checkoutOrder:uuid}/transfer', [CheckoutController::class, 'storeTransfer'])->middleware('throttle:checkout')->name('checkout.transfer.store');

Route::middleware('throttle:public-verification')->group(function () {
    Route::get('/verify/invoice/{invoice:public_token}', [InvoiceController::class, 'verify'])->name('invoices.verify');
    Route::get('/verify/invoice/{invoice:public_token}/qr', [InvoiceController::class, 'qr'])->name('invoices.qr');
    Route::get('/verify/preview', [InvoiceController::class, 'preview'])->name('invoices.verify.preview');
    Route::get('/verify/preview/qr', [InvoiceController::class, 'previewQr'])->name('invoices.preview.qr');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::get('/master/login', [LoginController::class, 'createMaster'])->name('master.login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:login')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:login')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/system-updates', SystemUpdatesController::class)->middleware('throttle:60,1')->name('system-updates');

    Route::middleware('access.active')->group(function () {
        Route::get('/change-password', [ForcedPasswordController::class, 'edit'])->name('password.force.edit');
        Route::put('/change-password', [ForcedPasswordController::class, 'update'])->middleware('throttle:critical')->name('password.force.update');

        Route::middleware('password.changed')->group(function () {
            Route::get('/two-factor/setup', [MfaController::class, 'setup'])->name('auth.mfa.setup');
            Route::post('/two-factor/setup', [MfaController::class, 'confirm'])->middleware('throttle:mfa')->name('auth.mfa.confirm');
            Route::get('/two-factor/challenge', [MfaController::class, 'challenge'])->name('auth.mfa.challenge');
            Route::post('/two-factor/challenge', [MfaController::class, 'verify'])->middleware('throttle:mfa')->name('auth.mfa.verify');

            Route::prefix('master')->name('master.')->middleware(['master', 'mfa.verified'])->group(function () {
                Route::get('/', MasterDashboardController::class)->name('dashboard');
                Route::get('/companies', [MasterCompanyController::class, 'index'])->name('companies.index');
                Route::post('/companies', [MasterCompanyController::class, 'store'])->middleware('throttle:critical')->name('companies.store');
                Route::patch('/companies/{company}/toggle', [MasterCompanyController::class, 'toggle'])->middleware('throttle:critical')->name('companies.toggle');
                Route::get('/licenses', [MasterLicenseController::class, 'index'])->name('licenses.index');
                Route::post('/licenses', [MasterLicenseController::class, 'store'])->middleware('throttle:critical')->name('licenses.store');
                Route::put('/licenses/{license}', [MasterLicenseController::class, 'update'])->middleware('throttle:critical')->name('licenses.update');
                Route::get('/plans', [MasterCommercialPlanController::class, 'index'])->name('plans.index');
                Route::post('/plans', [MasterCommercialPlanController::class, 'store'])->middleware('throttle:critical')->name('plans.store');
                Route::put('/plans/{commercialPlan}', [MasterCommercialPlanController::class, 'update'])->middleware('throttle:critical')->name('plans.update');
                Route::patch('/plans/{commercialPlan}/toggle', [MasterCommercialPlanController::class, 'toggle'])->middleware('throttle:critical')->name('plans.toggle');
                Route::get('/payments', [MasterPaymentController::class, 'index'])->name('payments.index');
                Route::put('/payments/settings', [MasterPaymentSettingController::class, 'update'])->middleware('throttle:critical')->name('payments.settings.update');
                Route::get('/payments/{checkoutOrder:uuid}', [MasterPaymentController::class, 'show'])->name('payments.show');
                Route::get('/payments/{checkoutOrder:uuid}/receipts/{submission}', [MasterPaymentController::class, 'receipt'])->name('payments.receipt');
                Route::post('/payments/{checkoutOrder:uuid}/approve', [MasterPaymentController::class, 'approve'])->middleware('throttle:admin-authorization')->name('payments.approve');
                Route::post('/payments/{checkoutOrder:uuid}/reject', [MasterPaymentController::class, 'reject'])->middleware('throttle:admin-authorization')->name('payments.reject');
                Route::post('/payments/{checkoutOrder:uuid}/issue', [MasterPaymentController::class, 'issue'])->middleware('throttle:admin-authorization')->name('payments.issue');
                Route::get('/roles', [MasterRoleController::class, 'index'])->name('roles.index');
                Route::post('/roles', [MasterRoleController::class, 'store'])->middleware('throttle:critical')->name('roles.store');
                Route::put('/roles/{role}', [MasterRoleController::class, 'update'])->middleware('throttle:critical')->name('roles.update');
                Route::patch('/roles/{role}/toggle', [MasterRoleController::class, 'toggle'])->middleware('throttle:critical')->name('roles.toggle');
                Route::delete('/roles/{role}', [MasterRoleController::class, 'destroy'])->middleware('throttle:critical')->name('roles.destroy');
                Route::get('/users', [MasterUserController::class, 'index'])->name('users.index');
                Route::post('/users', [MasterUserController::class, 'store'])->middleware('throttle:critical')->name('users.store');
                Route::put('/users/{user}', [MasterUserController::class, 'update'])->middleware('throttle:critical')->name('users.update');
                Route::patch('/users/{user}/toggle', [MasterUserController::class, 'toggle'])->middleware('throttle:critical')->name('users.toggle');
                Route::post('/users/{user}/reset-password', [MasterUserController::class, 'resetPassword'])->middleware('throttle:critical')->name('users.reset-password');
                Route::get('/audit', [MasterAuditLogController::class, 'index'])->name('audit.index');
            });

            Route::get('/roles', fn () => redirect()->route('master.roles.index'))->middleware(['master', 'mfa.verified'])->name('roles.index');

            Route::middleware(['tenant', 'mfa.verified'])->group(function () {
                Route::get('/dashboard', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');
                Route::get('/profile', [ProfileController::class, 'index'])->middleware('can:profile.view')->name('profile');
                Route::get('/users', [CompanyUserController::class, 'index'])->middleware('can:users.view')->name('users.index');
                Route::post('/users', [CompanyUserController::class, 'store'])->middleware(['can:users.create', 'can:users.assign_role', 'throttle:critical'])->name('users.store');
                Route::put('/users/{user}', [CompanyUserController::class, 'update'])->middleware(['can:users.update', 'can:users.assign_role', 'throttle:critical'])->name('users.update');
                Route::patch('/users/{user}/toggle', [CompanyUserController::class, 'toggle'])->middleware(['can:users.activate', 'throttle:critical'])->name('users.toggle');
                Route::post('/users/{user}/reset-password', [CompanyUserController::class, 'resetPassword'])->middleware(['can:users.reset_password', 'throttle:critical'])->name('users.reset-password');

                Route::get('/audit', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit.index');
                Route::get('/company', [CompanyController::class, 'index'])->middleware('can:company.view')->name('company.index');
                Route::put('/company', [CompanyController::class, 'update'])->middleware('can:company.update')->name('company.update');
                Route::post('/company/fiscal-authorizations', [CompanyController::class, 'storeFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.store');
                Route::put('/company/fiscal-authorizations/{authorization}', [CompanyController::class, 'updateFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.update');
                Route::delete('/company/fiscal-authorizations/{authorization}', [CompanyController::class, 'deleteFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.delete');
                Route::patch('/company/fiscal-authorizations/{authorization}/toggle', [CompanyController::class, 'toggleFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.toggle');
                Route::get('/company/logo', [CompanyController::class, 'logo'])->name('company.logo');
                Route::post('/company/templates/{template}/select', [CompanyController::class, 'selectTemplate'])->middleware('can:company.templates_manage')->name('company.templates.select');
                Route::put('/company/templates/{template}', [CompanyController::class, 'updateTemplate'])->middleware('can:company.templates_manage')->name('company.templates.update');

                Route::get('/inventory', [InventoryController::class, 'index'])->middleware('can:inventory.view')->name('inventory.index');
                Route::post('/inventory/tank', [InventoryController::class, 'storeInitialTank'])->middleware(['can:inventory.settings_update', 'throttle:critical'])->name('inventory.tank.store');
                Route::put('/inventory/tank/reserve', [InventoryController::class, 'updateReserve'])->middleware(['can:inventory.reserve_update', 'throttle:critical'])->name('inventory.reserve.update');
                Route::put('/inventory/tank/settings', [InventoryController::class, 'updateTankSettings'])->middleware(['can:inventory.settings_update', 'throttle:critical'])->name('inventory.tank.settings.update');
                Route::post('/inventory/readings', [InventoryController::class, 'storeReading'])->middleware(['can:inventory.reading_create', 'throttle:critical'])->name('inventory.readings.store');
                Route::post('/inventory/purchases', [InventoryController::class, 'storePurchase'])->middleware(['can:purchases.create', 'throttle:critical'])->name('inventory.purchases.store');
                Route::post('/inventory/adjustments', [InventoryController::class, 'storeAdjustment'])->middleware(['can:inventory.adjustment_create', 'throttle:critical'])->name('inventory.adjustments.store');
                Route::post('/inventory/purchases/{purchase}/documents', [InventoryController::class, 'uploadPurchaseDocument'])->middleware(['can:purchases.documents', 'throttle:critical'])->name('inventory.purchases.documents.store');
                Route::get('/inventory/purchases/{purchase}/documents/{document}', [InventoryController::class, 'showPurchaseDocument'])->middleware('can:purchases.view')->name('inventory.purchases.documents.show');
                Route::post('/inventory/purchases/{purchase}/approve', [InventoryController::class, 'approvePurchase'])->middleware(['can:purchases.approve', 'throttle:critical'])->name('inventory.purchases.approve');
                Route::post('/inventory/purchases/{purchase}/reject', [InventoryController::class, 'rejectPurchase'])->middleware(['can:purchases.reject', 'throttle:critical'])->name('inventory.purchases.reject');

                Route::get('/sales', [SalesController::class, 'index'])->middleware('can:sales.view')->name('sales.index');
                Route::get('/sales/customer-rnc', [SalesController::class, 'lookupCustomer'])->middleware(['can:sales.view', 'throttle:rnc-lookup'])->name('sales.customer-rnc');
                Route::post('/sales', [SalesController::class, 'store'])->middleware(['can:sales.create', 'throttle:critical'])->name('sales.store');
                Route::get('/sales/{sale}', [SalesController::class, 'show'])->middleware('can:sales.view')->name('sales.show');
                Route::post('/sales/{sale}/void-request', [SalesController::class, 'requestVoid'])->middleware(['can:sales.void_request', 'throttle:critical'])->name('sales.void-request');
                Route::post('/sales/{sale}/void', [SalesController::class, 'void'])->middleware(['can:sales.void_request', 'throttle:admin-authorization'])->name('sales.void');

                Route::get('/dispensers', [DispenserController::class, 'index'])->middleware('can:dispensers.view')->name('dispensers.index');
                Route::post('/dispensers', [DispenserController::class, 'store'])->middleware(['can:dispensers.manage', 'throttle:critical'])->name('dispensers.store');
                Route::put('/dispensers/pricing', [DispenserController::class, 'updatePricing'])->middleware(['can:dispensers.pricing_update', 'throttle:critical'])->name('dispensers.pricing.update');
                Route::put('/dispensers/{dispenser}', [DispenserController::class, 'update'])->middleware(['can:dispensers.manage', 'throttle:critical'])->name('dispensers.update');

                Route::get('/purchases', [InventoryController::class, 'purchasesIndex'])->middleware('can:purchases.view')->name('purchases.index');
                Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('can:suppliers.view')->name('suppliers.index');
                Route::post('/suppliers', [SupplierController::class, 'store'])->middleware(['can:suppliers.manage', 'throttle:critical'])->name('suppliers.store');
                Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware(['can:suppliers.manage', 'throttle:critical'])->name('suppliers.update');
                Route::patch('/suppliers/{supplier}/toggle', [SupplierController::class, 'toggle'])->middleware(['can:suppliers.manage', 'throttle:critical'])->name('suppliers.toggle');

                Route::get('/cash', [CashShiftController::class, 'index'])->middleware('can:cash.view')->name('cash.index');
                Route::get('/cash/{shift}/pdf', [CashShiftController::class, 'downloadPdf'])->middleware('can:cash.view')->name('cash.pdf');
                Route::get('/cash/{shift}/print', [CashShiftController::class, 'printReport'])->middleware('can:cash.view')->name('cash.print');
                Route::get('/cash/{shift}', [CashShiftController::class, 'show'])->middleware('can:cash.view')->name('cash.show');
                Route::post('/cash/open', [CashShiftController::class, 'open'])->middleware(['can:cash.open', 'throttle:critical'])->name('cash.open');
                Route::post('/cash/{shift}/movements', [CashShiftController::class, 'movement'])->middleware(['can:cash.movement_create', 'throttle:critical'])->name('cash.movements.store');
                Route::post('/cash/{shift}/submit-close', [CashShiftController::class, 'submitClose'])->middleware(['can:cash.close', 'throttle:critical'])->name('cash.submit-close');
                Route::post('/cash/{shift}/approve', [CashShiftController::class, 'approve'])->middleware(['can:cash.approve', 'throttle:critical'])->name('cash.approve');
                Route::get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
                Route::get('/invoice-control', [InvoiceControlController::class, 'index'])->middleware('can:invoice_control.view')->name('invoice-control.index');
                Route::post('/invoice-control/void-authorizations/{authorization}/approve', [InvoiceControlController::class, 'approve'])->middleware(['can:invoice_control.authorize', 'throttle:admin-authorization'])->name('invoice-control.void-authorizations.approve');
                Route::post('/invoice-control/void-authorizations/{authorization}/reject', [InvoiceControlController::class, 'reject'])->middleware(['can:invoice_control.authorize', 'throttle:admin-authorization'])->name('invoice-control.void-authorizations.reject');

                Route::get('/maintenance', [MaintenanceController::class, 'index'])->middleware('can:maintenance.view')->name('maintenance.index');
                Route::post('/maintenance', [MaintenanceController::class, 'store'])->middleware(['can:maintenance.manage', 'throttle:critical'])->name('maintenance.store');
                Route::put('/maintenance/{task}', [MaintenanceController::class, 'update'])->middleware(['can:maintenance.manage', 'throttle:critical'])->name('maintenance.update');
                Route::patch('/maintenance/{task}/complete', [MaintenanceController::class, 'complete'])->middleware(['can:maintenance.complete', 'throttle:critical'])->name('maintenance.complete');
                Route::patch('/maintenance/{task}/cancel', [MaintenanceController::class, 'cancel'])->middleware(['can:maintenance.cancel', 'throttle:critical'])->name('maintenance.cancel');
                Route::get('/maintenance/{task}/attachment', [MaintenanceController::class, 'attachment'])->middleware('can:maintenance.view')->name('maintenance.attachment');

                Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
                Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            });
        });
    });
});
