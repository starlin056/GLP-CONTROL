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
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ReceivableController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispenserController;
use App\Http\Controllers\FiscalBackupController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\CommercialInquiryController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceControlController;
use App\Http\Controllers\InvoiceExportController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\LicensePaymentController;
use App\Http\Controllers\MSellerWebhookController;
use App\Http\Controllers\PayPalCheckoutController;
use App\Http\Controllers\PayPalWebhookController;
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
use App\Http\Controllers\UserManualController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');
Route::post('/demostracion', [CommercialInquiryController::class, 'store'])->middleware('throttle:demo-request')->name('demo.store');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/politica-de-seguridad', [LegalController::class, 'security'])->name('legal.security');
Route::get('/politica-de-privacidad', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/terminos-y-condiciones', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/checkout/consulta-rnc', [CheckoutController::class, 'lookupRnc'])->middleware('throttle:rnc-lookup')->name('checkout.rnc-lookup');
Route::get('/checkout/{commercialPlan:code}', [CheckoutController::class, 'create'])->name('checkout.create');
Route::post('/checkout/{commercialPlan:code}', [CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
Route::get('/checkout/status/{checkoutOrder:uuid}', [CheckoutController::class, 'show'])->middleware('throttle:checkout')->name('checkout.show');
Route::post('/checkout/status/{checkoutOrder:uuid}/transfer', [CheckoutController::class, 'storeTransfer'])->middleware('throttle:checkout')->name('checkout.transfer.store');
Route::get('/checkout/status/{checkoutOrder:uuid}/paypal', [PayPalCheckoutController::class, 'showPublic'])->middleware('throttle:checkout')->name('checkout.paypal.show');
Route::post('/checkout/status/{checkoutOrder:uuid}/paypal/order', [PayPalCheckoutController::class, 'createPublicOrder'])->middleware('throttle:checkout')->name('checkout.paypal.order');
Route::post('/checkout/status/{checkoutOrder:uuid}/paypal/capture', [PayPalCheckoutController::class, 'capturePublic'])->middleware('throttle:checkout')->name('checkout.paypal.capture');
Route::post('/webhooks/paypal', [PayPalWebhookController::class, 'handle'])->middleware('throttle:payment-webhook')->name('webhooks.paypal');
Route::match(['get', 'post'], '/webhooks/mseller/ecf', [MSellerWebhookController::class, 'handle'])->middleware('throttle:payment-webhook')->name('webhooks.mseller.ecf');
Route::get('/renovar-licencia/{company}/{user}', [LicensePaymentController::class, 'showExpiredRenewal'])->middleware(['signed', 'throttle:60,1'])->name('license.renew.expired');
Route::post('/renovar-licencia/{company}/{user}', [LicensePaymentController::class, 'processRenewalTransfer'])->middleware(['signed', 'throttle:checkout'])->name('license.renew.expired.submit');
Route::post('/renovar-licencia/{company}/{user}/paypal/order', [PayPalCheckoutController::class, 'createExpiredRenewalOrder'])->middleware(['signed', 'throttle:checkout'])->name('license.renew.expired.paypal.order');
Route::post('/renovar-licencia/{company}/{user}/paypal/capture', [PayPalCheckoutController::class, 'captureExpiredRenewal'])->middleware(['signed', 'throttle:checkout'])->name('license.renew.expired.paypal.capture');
Route::get('/respaldos-fiscales/descargar/{company}/{file}', [FiscalBackupController::class, 'signedDownload'])->where('company', '[0-9]+')->where('file', '[A-Za-z0-9._-]+')->middleware(['signed', 'throttle:60,1'])->name('backups.signed-download');
Route::get('/exportar-facturas/descargar/{company}/{file}', [InvoiceExportController::class, 'publicSignedDownload'])->where('company', '[0-9]+')->where('file', '[A-Za-z0-9._-]+')->middleware(['signed', 'throttle:60,1'])->name('invoice-exports.public-download');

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
            Route::get('/user-manual', [UserManualController::class, 'index'])->middleware('mfa.verified')->name('user-manual.index');

            Route::prefix('master')->name('master.')->middleware(['master', 'mfa.verified'])->group(function () {
                Route::get('/', MasterDashboardController::class)->name('dashboard');
                Route::get('/ecf-engine', [MasterCompanyController::class, 'ecfEngineDashboard'])->name('ecf-engine.index');
                Route::get('/companies', [MasterCompanyController::class, 'index'])->name('companies.index');
                Route::post('/companies', [MasterCompanyController::class, 'store'])->middleware('throttle:critical')->name('companies.store');
                Route::get('/companies/{company}', [MasterCompanyController::class, 'show'])->name('companies.show');
                Route::post('/companies/{company}/plan/preview', [MasterCompanyController::class, 'previewPlan'])->middleware('throttle:critical')->name('companies.plan.preview');
                Route::post('/companies/{company}/plan', [MasterCompanyController::class, 'applyPlan'])->middleware('throttle:critical')->name('companies.plan.apply');
                Route::post('/companies/{company}/modules', [MasterCompanyController::class, 'overrideModule'])->middleware('throttle:critical')->name('companies.modules.override');
                Route::patch('/companies/{company}/toggle', [MasterCompanyController::class, 'toggle'])->middleware('throttle:critical')->name('companies.toggle');
                Route::put('/companies/{company}/mseller', [MasterCompanyController::class, 'updateMseller'])->middleware('throttle:critical')->name('companies.mseller.update');
                Route::post('/companies/{company}/mseller/quick-sellernet', [MasterCompanyController::class, 'quickSetupSellerNet'])->middleware('throttle:critical')->name('companies.mseller.quick-sellernet');
                Route::post('/companies/{company}/mseller/cert-set', [MasterCompanyController::class, 'runCertTestSet'])->middleware('throttle:critical')->name('companies.mseller.cert-set');
                Route::get('/companies/{company}/ecf/{ecfDocument}/xml', [MasterCompanyController::class, 'downloadEcfXml'])->name('companies.ecf.xml');
                Route::get('/companies/{company}/ecf/{ecfDocument}/print', [MasterCompanyController::class, 'printEcfDocument'])->name('companies.ecf.print');
                Route::get('/companies/{company}/ecf/{ecfDocument}/pdf', [MasterCompanyController::class, 'downloadEcfDocumentPdf'])->name('companies.ecf.pdf');
                Route::get('/companies/{company}/ecf/certification-ri-zip', [MasterCompanyController::class, 'downloadCertificationSetZip'])->name('companies.ecf.ri-zip');
                Route::post('/companies/{company}/mseller/test', [MasterCompanyController::class, 'testMseller'])->middleware('throttle:critical')->name('companies.mseller.test');
                Route::post('/companies/{company}/mseller/test-invoice', [MasterCompanyController::class, 'testInvoice'])->middleware('throttle:critical')->name('companies.mseller.test-invoice');
                Route::post('/companies/{company}/mseller/certificate', [MasterCompanyController::class, 'uploadCertificate'])->middleware('throttle:critical')->name('companies.mseller.certificate.upload');
                Route::post('/companies/{company}/mseller/certificate-sync', [MasterCompanyController::class, 'syncCertificate'])->middleware('throttle:critical')->name('companies.mseller.certificate.sync');
                Route::post('/companies/{company}/mseller/sync-documents', [MasterCompanyController::class, 'syncDocuments'])->middleware('throttle:critical')->name('companies.mseller.sync-documents');
                Route::post('/companies/{company}/ecf/reconcile', [MasterCompanyController::class, 'reconcileDgii'])->middleware('throttle:critical')->name('companies.ecf.reconcile');
                Route::post('/companies/{company}/backups/prepare', [FiscalBackupController::class, 'prepareMasterBackup'])->middleware('throttle:backup-batch')->name('companies.backups.prepare');
                Route::post('/companies/{company}/backups/download', [FiscalBackupController::class, 'downloadMasterBackup'])->middleware('throttle:critical')->name('companies.backups.download');
                Route::post('/companies/{company}/backups/email', [FiscalBackupController::class, 'emailMasterBackup'])->middleware('throttle:critical')->name('companies.backups.email');
                Route::get('/companies/{company}/ecf/remote-xml', [MasterCompanyController::class, 'downloadRemoteEcfXml'])->name('companies.ecf.remote-xml');
                Route::get('/licenses', [MasterLicenseController::class, 'index'])->name('licenses.index');
                Route::post('/licenses', [MasterLicenseController::class, 'store'])->middleware('throttle:critical')->name('licenses.store');
                Route::put('/licenses/{license}', [MasterLicenseController::class, 'update'])->middleware('throttle:critical')->name('licenses.update');
                Route::post('/licenses/{license}/quick-renew', [MasterLicenseController::class, 'quickRenew'])->middleware('throttle:critical')->name('licenses.quick-renew');
                Route::patch('/licenses/{license}/toggle-status', [MasterLicenseController::class, 'toggleStatus'])->middleware('throttle:critical')->name('licenses.toggle-status');
                Route::post('/licenses/{license}/plan', [MasterLicenseController::class, 'changePlan'])->middleware('throttle:critical')->name('licenses.change-plan');
                Route::get('/plans', [MasterCommercialPlanController::class, 'index'])->name('plans.index');
                Route::post('/plans', [MasterCommercialPlanController::class, 'store'])->middleware('throttle:critical')->name('plans.store');
                Route::put('/plans/{commercialPlan}', [MasterCommercialPlanController::class, 'update'])->middleware('throttle:critical')->name('plans.update');
                Route::patch('/plans/{commercialPlan}/toggle', [MasterCommercialPlanController::class, 'toggle'])->middleware('throttle:critical')->name('plans.toggle');
                Route::get('/payments/create', [MasterPaymentController::class, 'create'])->name('payments.create');
                Route::post('/payments/create', [MasterPaymentController::class, 'store'])->middleware('throttle:critical')->name('payments.store');
                Route::get('/payments', [MasterPaymentController::class, 'index'])->name('payments.index');
                Route::put('/payments/settings', [MasterPaymentSettingController::class, 'update'])->middleware('throttle:critical')->name('payments.settings.update');
                Route::get('/payments/{checkoutOrder:uuid}', [MasterPaymentController::class, 'show'])->name('payments.show');
                Route::get('/payments/{checkoutOrder:uuid}/receipts/{submission}', [MasterPaymentController::class, 'receipt'])->name('payments.receipt');
                Route::post('/payments/{checkoutOrder:uuid}/approve', [MasterPaymentController::class, 'approve'])->middleware('throttle:admin-authorization')->name('payments.approve');
                Route::post('/payments/{checkoutOrder:uuid}/reject', [MasterPaymentController::class, 'reject'])->middleware('throttle:admin-authorization')->name('payments.reject');
                Route::post('/payments/{checkoutOrder:uuid}/cancel', [MasterPaymentController::class, 'cancel'])->middleware('throttle:admin-authorization')->name('payments.cancel');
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
                Route::get('/buscar', GlobalSearchController::class)->middleware('throttle:global-search')->name('search');
                Route::get('/dashboard', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');
                Route::get('/profile', [ProfileController::class, 'index'])->middleware('can:profile.view')->name('profile');
                Route::get('/users', [CompanyUserController::class, 'index'])->middleware('can:users.view')->name('users.index');
                Route::post('/users', [CompanyUserController::class, 'store'])->middleware(['can:users.create', 'can:users.assign_role', 'throttle:critical'])->name('users.store');
                Route::put('/users/{user}', [CompanyUserController::class, 'update'])->middleware(['can:users.update', 'can:users.assign_role', 'throttle:critical'])->name('users.update');
                Route::patch('/users/{user}/toggle', [CompanyUserController::class, 'toggle'])->middleware(['can:users.activate', 'throttle:critical'])->name('users.toggle');
                Route::post('/users/{user}/reset-password', [CompanyUserController::class, 'resetPassword'])->middleware(['can:users.reset_password', 'throttle:critical'])->name('users.reset-password');

                Route::get('/audit', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit.index');
                Route::get('/company', [CompanyController::class, 'index'])->middleware('can:company.view')->name('company.index');
                Route::get('/company/rnc-lookup', [CompanyController::class, 'lookupRnc'])->middleware(['can:company.view', 'throttle:rnc-lookup'])->name('company.rnc-lookup');
                Route::put('/company', [CompanyController::class, 'update'])->middleware('can:company.update')->name('company.update');
                Route::get('/licencia/pagar', [LicensePaymentController::class, 'showPay'])->middleware('can:licensing.pay')->name('license.pay');
                Route::post('/licencia/pagar', [LicensePaymentController::class, 'processRenewalTransfer'])->middleware(['can:licensing.pay', 'throttle:checkout'])->name('license.pay.submit');
                Route::post('/licencia/pagar/paypal/order', [PayPalCheckoutController::class, 'createLicenseOrder'])->middleware(['can:licensing.pay', 'throttle:checkout'])->name('license.pay.paypal.order');
                Route::post('/licencia/pagar/paypal/capture', [PayPalCheckoutController::class, 'captureLicense'])->middleware(['can:licensing.pay', 'throttle:checkout'])->name('license.pay.paypal.capture');
                Route::post('/company/fiscal-authorizations', [CompanyController::class, 'storeFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.store');
                Route::put('/company/fiscal-authorizations/{authorization}', [CompanyController::class, 'updateFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.update');
                Route::delete('/company/fiscal-authorizations/{authorization}', [CompanyController::class, 'deleteFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.delete');
                Route::patch('/company/fiscal-authorizations/{authorization}/toggle', [CompanyController::class, 'toggleFiscal'])->middleware('can:company.fiscal_manage')->name('company.fiscal.toggle');
                Route::get('/company/logo', [CompanyController::class, 'logo'])->name('company.logo');
                Route::post('/company/templates/{template}/select', [CompanyController::class, 'selectTemplate'])->middleware('can:company.templates_manage')->name('company.templates.select');
                Route::put('/company/templates/{template}', [CompanyController::class, 'updateTemplate'])->middleware('can:company.templates_manage')->name('company.templates.update');
                Route::post('/company/ecf/provision', [CompanyController::class, 'provisionZarelaFact'])->middleware('can:company.fiscal_manage')->name('company.ecf.provision');
                Route::post('/company/ecf/certificate-session', [CompanyController::class, 'certificateSessionZarelaFact'])->middleware('can:company.fiscal_manage')->name('company.ecf.certificate-session');
                Route::post('/company/ecf/certification-session', [CompanyController::class, 'certificationSessionZarelaFact'])->middleware('can:company.fiscal_manage')->name('company.ecf.certification-session');
                Route::get('/company/ecf/production-state', [CompanyController::class, 'productionStateZarelaFact'])->middleware('can:company.fiscal_manage')->name('company.ecf.production-state');
                Route::post('/company/ecf/certificate', [CompanyController::class, 'uploadCertificate'])->middleware(['can:company.fiscal_manage', 'throttle:critical'])->name('company.ecf.certificate.upload');
                Route::post('/company/ecf/mseller/test', [CompanyController::class, 'testMsellerConnection'])->middleware('can:company.fiscal_manage')->name('company.ecf.mseller.test');
                Route::post('/company/ecf/mseller/test-invoice', [CompanyController::class, 'sendMsellerTestInvoice'])->middleware(['can:company.fiscal_manage', 'throttle:critical'])->name('company.ecf.mseller.test-invoice');
                Route::post('/company/ecf/mseller/sync', [CompanyController::class, 'syncMsellerPending'])->middleware(['can:company.fiscal_manage', 'throttle:critical'])->name('company.ecf.mseller.sync');
                Route::post('/company/ecf/reconcile', [CompanyController::class, 'reconcileDgii'])->middleware(['can:company.fiscal_manage', 'throttle:critical'])->name('company.ecf.reconcile');
                Route::post('/company/backups/prepare', [FiscalBackupController::class, 'prepareCompanyBackup'])->middleware('throttle:backup-batch')->name('company.backups.prepare');
                Route::post('/company/backups/download', [FiscalBackupController::class, 'downloadCompanyBackup'])->middleware('throttle:critical')->name('company.backups.download');
                Route::post('/company/backups/email', [FiscalBackupController::class, 'emailCompanyBackup'])->middleware('throttle:critical')->name('company.backups.email');
                Route::put('/company/ecf/contingency', [CompanyController::class, 'updateContingencyMode'])->middleware(['can:company.fiscal_manage', 'throttle:critical'])->name('company.ecf.contingency');

                Route::get('/inventory', [InventoryController::class, 'index'])->middleware('can:inventory.view')->name('inventory.index');
                Route::post('/inventory/tank', [InventoryController::class, 'storeInitialTank'])->middleware(['can:inventory.settings_update', 'throttle:critical'])->name('inventory.tank.store');
                Route::put('/inventory/tank/reserve', [InventoryController::class, 'updateReserve'])->middleware(['can:inventory.reserve_update', 'throttle:critical'])->name('inventory.reserve.update');
                Route::put('/inventory/tank/settings', [InventoryController::class, 'updateTankSettings'])->middleware(['can:inventory.settings_update', 'throttle:critical'])->name('inventory.tank.settings.update');
                Route::post('/inventory/readings', [InventoryController::class, 'storeReading'])->middleware(['can:inventory.reading_create', 'throttle:critical'])->name('inventory.readings.store');
                Route::post('/inventory/purchases', [InventoryController::class, 'storePurchase'])->middleware(['can:purchases.create', 'throttle:critical'])->name('inventory.purchases.store');
                Route::put('/inventory/purchases/{purchase}', [InventoryController::class, 'updatePurchase'])->middleware(['can:purchases.create', 'throttle:critical'])->name('inventory.purchases.update');
                Route::post('/inventory/adjustments', [InventoryController::class, 'storeAdjustment'])->middleware(['can:inventory.adjustment_create', 'throttle:critical'])->name('inventory.adjustments.store');
                Route::post('/inventory/purchases/{purchase}/documents', [InventoryController::class, 'uploadPurchaseDocument'])->middleware(['can:purchases.documents', 'throttle:critical'])->name('inventory.purchases.documents.store');
                Route::get('/inventory/purchases/{purchase}/documents/{document}', [InventoryController::class, 'showPurchaseDocument'])->middleware('can:purchases.view')->name('inventory.purchases.documents.show');
                Route::post('/inventory/purchases/{purchase}/approve', [InventoryController::class, 'approvePurchase'])->middleware(['can:purchases.approve', 'throttle:critical'])->name('inventory.purchases.approve');
                Route::post('/inventory/purchases/{purchase}/reject', [InventoryController::class, 'rejectPurchase'])->middleware(['can:purchases.reject', 'throttle:critical'])->name('inventory.purchases.reject');

                Route::get('/sales', [SalesController::class, 'index'])->middleware('can:sales.view')->name('sales.index');
                Route::get('/sales/customer-rnc', [SalesController::class, 'lookupCustomer'])->middleware(['can:sales.view', 'throttle:rnc-lookup'])->name('sales.customer-rnc');
                Route::post('/sales', [SalesController::class, 'store'])->middleware(['can:sales.create', 'throttle:critical'])->name('sales.store');
                Route::get('/sales/{sale}', [SalesController::class, 'show'])->middleware('can:sales.view')->name('sales.show');
                Route::post('/sales/{sale}/sync-ecf', [SalesController::class, 'syncEcf'])->middleware(['can:sales.view', 'throttle:critical'])->name('sales.sync-ecf');
                Route::post('/sales/{sale}/void-request', [SalesController::class, 'requestVoid'])->middleware(['can:sales.void_request', 'throttle:critical'])->name('sales.void-request');
                Route::post('/sales/{sale}/void', [SalesController::class, 'void'])->middleware(['can:sales.void_request', 'throttle:admin-authorization'])->name('sales.void');

                Route::get('/clientes/consulta-rnc', [CustomerController::class, 'lookupRnc'])->middleware('throttle:rnc-lookup')->name('customers.rnc-lookup');
                Route::get('/clientes', [CustomerController::class, 'index'])->middleware('can:customers.view')->name('customers.index');
                Route::post('/clientes', [CustomerController::class, 'store'])->middleware(['can:customers.create', 'throttle:critical'])->name('customers.store');
                Route::get('/clientes/{customer}', [CustomerController::class, 'show'])->middleware('can:customers.view')->name('customers.show');
                Route::put('/clientes/{customer}', [CustomerController::class, 'update'])->middleware(['can:customers.update', 'throttle:critical'])->name('customers.update');

                Route::get('/cotizaciones', [QuoteController::class, 'index'])->middleware('can:quotes.view')->name('quotes.index');
                Route::get('/cotizaciones/nueva', [QuoteController::class, 'create'])->middleware('can:quotes.create')->name('quotes.create');
                Route::post('/cotizaciones', [QuoteController::class, 'store'])->middleware(['can:quotes.create', 'throttle:critical'])->name('quotes.store');
                Route::get('/cotizaciones/{quote}', [QuoteController::class, 'show'])->middleware('can:quotes.view')->name('quotes.show');
                Route::get('/cotizaciones/{quote}/editar', [QuoteController::class, 'edit'])->middleware('can:quotes.update')->name('quotes.edit');
                Route::put('/cotizaciones/{quote}', [QuoteController::class, 'update'])->middleware(['can:quotes.update', 'throttle:critical'])->name('quotes.update');
                Route::post('/cotizaciones/{quote}/estado', [QuoteController::class, 'transition'])->middleware('throttle:critical')->name('quotes.transition');
                Route::post('/cotizaciones/{quote}/duplicar', [QuoteController::class, 'duplicate'])->middleware(['can:quotes.create', 'throttle:critical'])->name('quotes.duplicate');
                Route::post('/cotizaciones/{quote}/convertir', [QuoteController::class, 'convert'])->middleware(['can:quotes.convert', 'throttle:critical'])->name('quotes.convert');
                Route::get('/cotizaciones/{quote}/pdf', [QuoteController::class, 'pdf'])->middleware('can:quotes.view')->name('quotes.pdf');

                Route::get('/cuentas-por-cobrar', [ReceivableController::class, 'index'])->middleware('can:receivables.view')->name('receivables.index');
                Route::get('/cuentas-por-cobrar/exportar', [ReceivableController::class, 'export'])->middleware('can:receivables.export')->name('receivables.export');
                Route::post('/cuentas-por-cobrar/cobros', [ReceivableController::class, 'collect'])->middleware(['can:receivables.collect', 'throttle:critical'])->name('receivables.collect');
                Route::post('/cuentas-por-cobrar/recibos/{receipt}/reversar', [ReceivableController::class, 'reverse'])->middleware(['can:receivables.reverse', 'throttle:critical'])->name('receivables.reverse');
                Route::get('/cuentas-por-cobrar/{receivable}', [ReceivableController::class, 'show'])->middleware('can:receivables.view')->name('receivables.show');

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
                Route::post('/invoice-control/ecf/administrative', [InvoiceControlController::class, 'storeAdministrativeEcf'])->middleware(['can:invoice_control.authorize', 'throttle:critical'])->name('invoice-control.ecf.store');
                Route::post('/invoice-control/ecf/void-sequences', [InvoiceControlController::class, 'voidUnusedSequences'])->middleware(['can:invoice_control.authorize', 'throttle:admin-authorization'])->name('invoice-control.ecf.void-sequences');
                Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'showPrint'])->middleware('can:invoice_control.view')->name('invoices.print');
                Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])->name('invoices.pdf');
                Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'sendEmail'])->middleware('throttle:critical')->name('invoices.email');

                Route::get('/exportar-facturas', [InvoiceExportController::class, 'index'])->name('invoice-exports.index');
                Route::post('/exportar-facturas/preparar', [InvoiceExportController::class, 'prepare'])->middleware('throttle:backup-batch')->name('invoice-exports.prepare');
                Route::post('/exportar-facturas/zip', [InvoiceExportController::class, 'downloadZip'])->middleware('throttle:critical')->name('invoice-exports.zip');
                Route::post('/exportar-facturas/pdf', [InvoiceExportController::class, 'downloadPdf'])->middleware('throttle:critical')->name('invoice-exports.pdf');
                Route::post('/exportar-facturas/excel', [InvoiceExportController::class, 'downloadExcel'])->middleware('throttle:critical')->name('invoice-exports.excel');
                Route::post('/exportar-facturas/correo', [InvoiceExportController::class, 'sendEmail'])->middleware('throttle:critical')->name('invoice-exports.email');
                Route::post('/exportar-facturas/correo-prueba', [InvoiceExportController::class, 'sendTestEmail'])->middleware('throttle:critical')->name('invoice-exports.email-test');
                Route::post('/exportar-facturas/programacion', [InvoiceExportController::class, 'updateMonthlySchedule'])->middleware('throttle:critical')->name('invoice-exports.schedule.update');
                Route::post('/exportar-facturas/destinatarios', [InvoiceExportController::class, 'storeRecipient'])->middleware('throttle:critical')->name('invoice-exports.recipients.store');
                Route::patch('/exportar-facturas/destinatarios/{recipient}/toggle', [InvoiceExportController::class, 'toggleRecipient'])->middleware('throttle:critical')->name('invoice-exports.recipients.toggle');
                Route::delete('/exportar-facturas/destinatarios/{recipient}', [InvoiceExportController::class, 'destroyRecipient'])->middleware('throttle:critical')->name('invoice-exports.recipients.destroy');
                Route::get('/exportar-facturas/archivo/{company}/{file}', [InvoiceExportController::class, 'signedDownload'])
                    ->where('company', '[0-9]+')
                    ->where('file', '[A-Za-z0-9._-]+')
                    ->middleware(['signed', 'throttle:60,1'])
                    ->name('invoice-exports.file');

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
