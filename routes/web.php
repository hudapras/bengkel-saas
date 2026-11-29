<?php

use App\Http\Controllers\Web\AuditLogWebController;
use App\Http\Controllers\Web\AuthWebController;
use App\Http\Controllers\Web\BookingPaymentWebController;
use App\Http\Controllers\Web\BookingWebController;
use App\Http\Controllers\Web\BranchWebController;
use App\Http\Controllers\Web\CheckinWebController;
use App\Http\Controllers\Web\CustomerWebController;
use App\Http\Controllers\Web\DashboardWebController;
use App\Http\Controllers\Web\EstimateWebController;
use App\Http\Controllers\Web\FleetCompanyWebController;
use App\Http\Controllers\Web\IntegrationMonitoringWebController;
use App\Http\Controllers\Web\InventoryWebController;
use App\Http\Controllers\Web\InvoiceWebController;
use App\Http\Controllers\Web\MechanicTaskWebController;
use App\Http\Controllers\Web\NotificationWebController;
use App\Http\Controllers\Web\PlatformAdminController;
use App\Http\Controllers\Web\PublicEstimateApprovalWebController;
use App\Http\Controllers\Web\PurchasingWebController;
use App\Http\Controllers\Web\QualityControlWebController;
use App\Http\Controllers\Web\ReportWebController;
use App\Http\Controllers\Web\RoleWebController;
use App\Http\Controllers\Web\ServiceWarrantyWebController;
use App\Http\Controllers\Web\TenantManagementWebController;
use App\Http\Controllers\Web\UserWebController;
use App\Http\Controllers\Web\VehicleTypeWebController;
use App\Http\Controllers\Web\VehicleWebController;
use App\Http\Controllers\Web\WorkOrderWebController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return auth()->user()->isSuperAdmin()
            ? redirect()->route('platform.dashboard')
            : redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

// Public Temporary OTP Estimate Approval Link (Rate-Limited, Tanpa Login)
Route::prefix('approval/{token}')->name('public.estimate-approval.')->middleware('throttle:otp-approval')->group(function (): void {
    Route::get('/', [PublicEstimateApprovalWebController::class, 'show'])->name('show');
    Route::post('/verify-otp', [PublicEstimateApprovalWebController::class, 'verifyOtp'])->name('verify-otp');
    Route::post('/decide', [PublicEstimateApprovalWebController::class, 'decide'])->name('decide');
});

// Guest Authentication & Invitation Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthWebController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthWebController::class, 'login'])->middleware('throttle:login')->name('login.submit');
    Route::get('/forgot-password', [AuthWebController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthWebController::class, 'sendResetLink'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [AuthWebController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthWebController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('password.update');
    Route::get('/invitations/{token}', [AuthWebController::class, 'showInvitation'])->name('invitations.show');
    Route::post('/invitations/{token}', [AuthWebController::class, 'acceptInvitation'])->name('invitations.accept');
});

// Authenticated Routes
Route::middleware(['auth', 'tenant.context'])->group(function (): void {
    Route::post('/logout', [AuthWebController::class, 'logout'])->name('logout');
    Route::get('/account/settings', [AuthWebController::class, 'accountSettings'])->name('account.settings');
    Route::put('/account/profile', [AuthWebController::class, 'updateProfile'])->name('account.profile.update');
    Route::put('/account/password', [AuthWebController::class, 'updatePassword'])->name('account.password.update');

    // Super Admin Platform Panel (/platform/*)
    Route::prefix('platform')->name('platform.')->middleware('platform.admin')->group(function (): void {
        Route::get('/dashboard', [PlatformAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/tenants', [PlatformAdminController::class, 'tenants'])->name('tenants.index');
        Route::post('/tenants', [PlatformAdminController::class, 'storeTenant'])->name('tenants.store');
        Route::get('/tenants/{tenant}', [PlatformAdminController::class, 'showTenant'])->name('tenants.show');
        Route::post('/tenants/{tenant}/activate', [PlatformAdminController::class, 'activateTenant'])->name('tenants.activate');
        Route::post('/tenants/{tenant}/suspend', [PlatformAdminController::class, 'suspendTenant'])->name('tenants.suspend');
        Route::post('/tenants/{tenant}/subscriptions', [PlatformAdminController::class, 'updateSubscription'])->name('tenants.subscriptions.update');

        Route::get('/subscription-plans', [PlatformAdminController::class, 'plans'])->name('plans.index');
        Route::post('/subscription-plans', [PlatformAdminController::class, 'storePlan'])->name('plans.store');
        Route::put('/subscription-plans/{plan}', [PlatformAdminController::class, 'updatePlan'])->name('plans.update');

        Route::get('/audit-logs', [PlatformAdminController::class, 'auditLogs'])->name('audit-logs.index');
        Route::get('/monitoring', [PlatformAdminController::class, 'monitoring'])->name('monitoring.index');
    });

    // Tenant Bengkel Workspace
    Route::middleware('tenant.user')->group(function (): void {
        Route::get('/dashboard', [DashboardWebController::class, 'index'])->name('dashboard');
        Route::post('/active-branch', [DashboardWebController::class, 'switchBranch'])->name('active-branch.switch');
        Route::get('/search', [DashboardWebController::class, 'globalSearch'])->name('global.search');
        Route::get('/subscription', [TenantManagementWebController::class, 'subscription'])->name('subscription.show');
        Route::get('/tenant-files/{uuid}', [TenantManagementWebController::class, 'streamFile'])->name('tenant.files.stream');
        Route::get('/audit-logs', [AuditLogWebController::class, 'index'])->name('audit-logs.index');
        Route::get('/reports', [ReportWebController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportWebController::class, 'export'])->name('reports.export');
        Route::get('/notifications', [NotificationWebController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{notification}/read', [NotificationWebController::class, 'markRead'])->name('notifications.read');

        // Rute operasional & master (mutasi dibatasi jika langganan habis, GET/ekspor tetap diizinkan)
        Route::middleware('subscription.writable')->group(function (): void {
            // Phase 1 Routes
            Route::get('/workshop-profile', [TenantManagementWebController::class, 'editProfile'])->name('workshop.profile');
            Route::put('/workshop-profile', [TenantManagementWebController::class, 'updateProfile'])->name('workshop.profile.update');

            Route::get('/branches', [BranchWebController::class, 'index'])->name('branches.index');
            Route::post('/branches', [BranchWebController::class, 'store'])->name('branches.store');
            Route::get('/branches/{branch}', [BranchWebController::class, 'show'])->name('branches.show');
            Route::put('/branches/{branch}', [BranchWebController::class, 'update'])->name('branches.update');
            Route::patch('/branches/{branch}/status', [BranchWebController::class, 'updateStatus'])->name('branches.status');

            Route::get('/users', [UserWebController::class, 'index'])->name('users.index');
            Route::post('/users', [UserWebController::class, 'store'])->name('users.store');
            Route::post('/users/invite', [UserWebController::class, 'invite'])->name('users.invite');
            Route::get('/users/{id}', [UserWebController::class, 'show'])->whereNumber('id')->name('users.show');
            Route::put('/users/{id}', [UserWebController::class, 'update'])->whereNumber('id')->name('users.update');
            Route::patch('/users/{id}/deactivate', [UserWebController::class, 'deactivate'])->whereNumber('id')->name('users.deactivate');
            Route::put('/users/{id}/reset-password', [UserWebController::class, 'resetPassword'])->whereNumber('id')->name('users.reset-password');

            Route::get('/roles', [RoleWebController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RoleWebController::class, 'store'])->name('roles.store');
            Route::put('/roles/{id}', [RoleWebController::class, 'update'])->whereNumber('id')->name('roles.update');

            Route::get('/customers-export', [CustomerWebController::class, 'export'])->name('customers.export');
            Route::get('/customers', [CustomerWebController::class, 'index'])->name('customers.index');
            Route::post('/customers', [CustomerWebController::class, 'store'])->name('customers.store');
            Route::get('/customers/{customer}', [CustomerWebController::class, 'show'])->name('customers.show');
            Route::put('/customers/{customer}', [CustomerWebController::class, 'update'])->name('customers.update');

            Route::get('/vehicles-export', [VehicleWebController::class, 'export'])->name('vehicles.export');
            Route::get('/vehicles', [VehicleWebController::class, 'index'])->name('vehicles.index');
            Route::post('/vehicles', [VehicleWebController::class, 'store'])->name('vehicles.store');
            Route::get('/vehicles/{vehicle}', [VehicleWebController::class, 'show'])->name('vehicles.show');
            Route::put('/vehicles/{vehicle}', [VehicleWebController::class, 'update'])->name('vehicles.update');
            Route::post('/vehicles/{vehicle}/sync-register', [VehicleWebController::class, 'syncRegister'])->name('vehicles.sync-register');
            Route::post('/vehicles/{vehicle}/sync-odometer', [VehicleWebController::class, 'syncOdometer'])->name('vehicles.sync-odometer');
            Route::post('/vehicles/{vehicle}/service-reminders', [VehicleWebController::class, 'storeReminder'])->name('vehicles.reminders.store');
            Route::post('/service-reminders/{reminder}/cancel', [VehicleWebController::class, 'cancelReminder'])->name('service-reminders.cancel');

            Route::get('/vehicle-types', [VehicleTypeWebController::class, 'index'])->name('vehicle-types.index');
            Route::put('/vehicle-types/{id}', [VehicleTypeWebController::class, 'update'])->whereNumber('id')->name('vehicle-types.update');
            Route::post('/vehicle-types/services', [VehicleTypeWebController::class, 'storeService'])->name('vehicle-types.services.store');

            // Phase 2A — Booking & DP Management
            Route::get('/bookings', [BookingWebController::class, 'index'])->name('bookings.index');
            Route::post('/bookings', [BookingWebController::class, 'store'])->name('bookings.store');
            Route::get('/bookings/{booking}', [BookingWebController::class, 'show'])->name('bookings.show');
            Route::post('/bookings/{booking}/confirm', [BookingWebController::class, 'confirm'])->name('bookings.confirm');
            Route::patch('/bookings/{booking}/reschedule', [BookingWebController::class, 'reschedule'])->name('bookings.reschedule');
            Route::post('/bookings/{booking}/cancel', [BookingWebController::class, 'cancel'])->name('bookings.cancel');

            Route::get('/dp-payments', [BookingPaymentWebController::class, 'index'])->name('booking-payments.index');
            Route::put('/dp-settings', [BookingPaymentWebController::class, 'updateSettings'])->name('dp-settings.update');
            Route::post('/bookings/{booking}/payments', [BookingPaymentWebController::class, 'store'])->name('bookings.payments.store');
            Route::post('/dp-payments/{payment}/verify', [BookingPaymentWebController::class, 'verify'])->name('booking-payments.verify');
            Route::post('/dp-payments/{payment}/refund', [BookingPaymentWebController::class, 'refund'])->name('booking-payments.refund');

            // Phase 2A — Vehicle Check-in & Inspection
            Route::get('/checkins', [CheckinWebController::class, 'index'])->name('checkins.index');
            Route::post('/checkins', [CheckinWebController::class, 'store'])->name('checkins.store');
            Route::get('/checkins/{checkin}', [CheckinWebController::class, 'show'])->name('checkins.show');

            // Phase 2A — Work Order Core
            Route::get('/work-orders', [WorkOrderWebController::class, 'index'])->name('work-orders.index');
            Route::get('/work-orders/{workOrder}', [WorkOrderWebController::class, 'show'])->name('work-orders.show');
            Route::post('/work-orders/{workOrder}/transition', [WorkOrderWebController::class, 'transition'])->name('work-orders.transition');
            Route::post('/work-orders/{workOrder}/items', [WorkOrderWebController::class, 'storeItem'])->name('work-orders.items.store');

            // Phase 2B — Estimation Versioning & Multi-Channel Approval
            Route::post('/work-orders/{workOrder}/estimates', [EstimateWebController::class, 'store'])->name('work-orders.estimates.store');
            Route::post('/estimate-versions/{version}/send', [EstimateWebController::class, 'send'])->name('estimate-versions.send');
            Route::post('/estimate-versions/{version}/otp-link', [EstimateWebController::class, 'generateOtpLink'])->name('estimate-versions.otp-link');
            Route::post('/estimate-versions/{version}/decide', [EstimateWebController::class, 'decidePortal'])->name('estimate-versions.decide');
            Route::post('/estimate-versions/{version}/manual-decision', [EstimateWebController::class, 'recordManualDecision'])->name('estimate-versions.manual-decision');
            Route::post('/mechanic-logs/{workLog}/convert-to-estimate', [EstimateWebController::class, 'convertFinding'])->name('mechanic-logs.convert-estimate');

            // Phase 2B — Mechanic Tasks, Assignments & Work Logs
            Route::get('/mechanic-tasks', [MechanicTaskWebController::class, 'index'])->name('mechanic-tasks.index');
            Route::post('/work-orders/{workOrder}/mechanic-assignments', [MechanicTaskWebController::class, 'assign'])->name('work-orders.mechanics.assign');
            Route::post('/work-orders/{workOrder}/mechanic-logs', [MechanicTaskWebController::class, 'storeLog'])->name('work-orders.mechanic-logs.store');

            // Phase 2C — Inventory, Spareparts, Stock Opname & Inter-Branch Transfers
            Route::get('/inventory', [InventoryWebController::class, 'index'])->name('inventory.index');
            Route::post('/inventory/categories', [InventoryWebController::class, 'storeCategory'])->name('inventory.categories.store');
            Route::post('/inventory/spareparts', [InventoryWebController::class, 'storeSparepart'])->name('inventory.spareparts.store');
            Route::post('/inventory/stock-in', [InventoryWebController::class, 'stockIn'])->name('inventory.stock-in');
            Route::put('/inventory/min-stock', [InventoryWebController::class, 'updateMinStock'])->name('inventory.min-stock.update');
            Route::post('/inventory/stock-out', [InventoryWebController::class, 'stockOut'])->name('inventory.stock-out');
            Route::post('/inventory/opnames', [InventoryWebController::class, 'storeOpname'])->name('inventory.opnames.store');
            Route::post('/inventory/opnames/{opname}/decide', [InventoryWebController::class, 'decideOpname'])->name('inventory.opnames.decide');
            Route::post('/inventory/transfers', [InventoryWebController::class, 'storeTransfer'])->name('inventory.transfers.store');
            Route::post('/inventory/transfers/{transfer}/receive', [InventoryWebController::class, 'receiveTransfer'])->name('inventory.transfers.receive');
            Route::post('/work-orders/{workOrder}/spareparts', [InventoryWebController::class, 'addSparepartToWorkOrder'])->name('work-orders.spareparts.store');
            Route::post('/work-orders/{workOrder}/stock-consumptions', [InventoryWebController::class, 'consumeOnWorkOrder'])->name('work-orders.stock-consumptions.store');
            Route::post('/stock-reservations/{reservation}/return', [InventoryWebController::class, 'returnFromWorkOrder'])->name('stock-reservations.return');

            // Phase 2D — Invoices, Cashier Payments, Credit Tempo, Void & Print
            Route::get('/invoices', [InvoiceWebController::class, 'index'])->name('invoices.index');
            Route::get('/invoices/{invoice}', [InvoiceWebController::class, 'show'])->name('invoices.show');
            Route::get('/invoices/{invoice}/print-a4', [InvoiceWebController::class, 'printA4'])->name('invoices.print-a4');
            Route::get('/invoices/{invoice}/print-thermal', [InvoiceWebController::class, 'printThermal'])->name('invoices.print-thermal');
            Route::post('/work-orders/{workOrder}/invoices', [InvoiceWebController::class, 'storeFromWorkOrder'])->name('work-orders.invoices.store');
            Route::post('/invoices/{invoice}/payments', [InvoiceWebController::class, 'storePayment'])->name('invoices.payments.store');
            Route::post('/invoices/{invoice}/online-payments', [InvoiceWebController::class, 'createOnlinePayment'])->name('invoices.online-payments.store');
            Route::post('/invoice-payments/{payment}/refund', [InvoiceWebController::class, 'refundPayment'])->name('invoice-payments.refund');
            Route::post('/invoices/{invoice}/approve-credit', [InvoiceWebController::class, 'approveCredit'])->name('invoices.approve-credit');
            Route::post('/invoices/{invoice}/void', [InvoiceWebController::class, 'voidAndReissue'])->name('invoices.void');

            // Phase 2E — Quality Control, Handover, Notifications & Fleet Management
            Route::post('/work-orders/{workOrder}/qc', [QualityControlWebController::class, 'store'])->name('work-orders.qc.store');
            Route::post('/work-orders/{workOrder}/handover', [QualityControlWebController::class, 'handover'])->name('work-orders.handover.store');
            Route::post('/notifications', [NotificationWebController::class, 'store'])->name('notifications.store');
            Route::put('/notifications/whatsapp-settings', [NotificationWebController::class, 'updateWhatsAppSettings'])->name('notifications.whatsapp-settings.update');

            Route::get('/fleet-companies', [FleetCompanyWebController::class, 'index'])->name('fleet-companies.index');
            Route::post('/fleet-companies', [FleetCompanyWebController::class, 'store'])->name('fleet-companies.store');
            Route::get('/fleet-companies/{fleetCompany}', [FleetCompanyWebController::class, 'show'])->name('fleet-companies.show');
            Route::get('/fleet-companies/{fleetCompany}/monthly-statement/export', [FleetCompanyWebController::class, 'exportMonthlyStatement'])->name('fleet-companies.monthly-statement.export');
            Route::put('/fleet-companies/{fleetCompany}', [FleetCompanyWebController::class, 'update'])->name('fleet-companies.update');
            Route::post('/fleet-companies/{fleetCompany}/divisions', [FleetCompanyWebController::class, 'storeDivision'])->name('fleet-companies.divisions.store');
            Route::post('/fleet-companies/{fleetCompany}/approval-tiers', [FleetCompanyWebController::class, 'storeApprovalTier'])->name('fleet-companies.approval-tiers.store');
            Route::post('/fleet-companies/{fleetCompany}/pics', [FleetCompanyWebController::class, 'upsertPic'])->name('fleet-companies.pics.store');
            Route::post('/fleet-companies/{fleetCompany}/vehicles', [FleetCompanyWebController::class, 'attachVehicle'])->name('fleet-companies.vehicles.store');

            // Phase 2G — Integration Outbox & Webhook Monitoring
            Route::get('/integrations', [IntegrationMonitoringWebController::class, 'index'])->name('integrations.index');
            Route::post('/integrations/outbox/{outbox}/retry', [IntegrationMonitoringWebController::class, 'retryOutbox'])->name('integrations.outbox.retry');
            Route::post('/integrations/events/{event}/retry', [IntegrationMonitoringWebController::class, 'retryEvent'])->name('integrations.events.retry');

            // Phase 2H & 4A — Purchasing Management (Suppliers, PO, GRN & Minimum Stock Alerts)
            Route::get('/purchasing', [PurchasingWebController::class, 'index'])->name('purchasing.index');
            Route::post('/purchasing/low-stock/notify', [PurchasingWebController::class, 'notifyLowStock'])->name('purchasing.low-stock.notify');
            Route::post('/purchasing/suppliers', [PurchasingWebController::class, 'storeSupplier'])->name('purchasing.suppliers.store');
            Route::put('/purchasing/suppliers/{supplier}', [PurchasingWebController::class, 'updateSupplier'])->name('purchasing.suppliers.update');
            Route::post('/purchasing/orders', [PurchasingWebController::class, 'storePurchaseOrder'])->name('purchasing.orders.store');
            Route::get('/purchasing/orders/{purchaseOrder}', [PurchasingWebController::class, 'show'])->name('purchasing.show');
            Route::post('/purchasing/orders/{purchaseOrder}/transition', [PurchasingWebController::class, 'transition'])->name('purchasing.orders.transition');
            Route::post('/purchasing/orders/{purchaseOrder}/receive', [PurchasingWebController::class, 'receive'])->name('purchasing.orders.receive');
            Route::post('/purchasing/receipt-items/{goodsReceiptItem}/return', [PurchasingWebController::class, 'returnItem'])->name('purchasing.receipt-items.return');

            // Phase 4D — Service Warranty & Rework Claims
            Route::get('/warranties', [ServiceWarrantyWebController::class, 'index'])->name('warranties.index');
            Route::put('/warranties/settings', [ServiceWarrantyWebController::class, 'updateSettings'])->name('warranties.settings.update');
            Route::post('/warranties', [ServiceWarrantyWebController::class, 'store'])->name('warranties.store');
            Route::post('/warranties/{warranty}/claims', [ServiceWarrantyWebController::class, 'submitClaim'])->name('warranties.claims.store');
            Route::post('/warranty-claims/{claim}/inspect', [ServiceWarrantyWebController::class, 'inspectClaim'])->name('warranty-claims.inspect');
            Route::post('/warranty-claims/{claim}/decide', [ServiceWarrantyWebController::class, 'decideClaim'])->name('warranty-claims.decide');
            Route::post('/warranty-claims/{claim}/rework', [ServiceWarrantyWebController::class, 'createRework'])->name('warranty-claims.rework');
        });
    });
});
