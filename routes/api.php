<?php

use App\Http\Controllers\Api\V1\AuditLogApiController;
use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\BookingApiController;
use App\Http\Controllers\Api\V1\BookingPaymentApiController;
use App\Http\Controllers\Api\V1\BranchApiController;
use App\Http\Controllers\Api\V1\CheckinApiController;
use App\Http\Controllers\Api\V1\CustomerApiController;
use App\Http\Controllers\Api\V1\EstimateApiController;
use App\Http\Controllers\Api\V1\FleetCompanyApiController;
use App\Http\Controllers\Api\V1\HealthCheckApiController;
use App\Http\Controllers\Api\V1\InventoryApiController;
use App\Http\Controllers\Api\V1\InvoiceApiController;
use App\Http\Controllers\Api\V1\MechanicTaskApiController;
use App\Http\Controllers\Api\V1\NotificationApiController;
use App\Http\Controllers\Api\V1\PaymentWebhookApiController;
use App\Http\Controllers\Api\V1\Phase7AutomationApiController;
use App\Http\Controllers\Api\V1\PlatformMaturityApiController;
use App\Http\Controllers\Api\V1\PublicEstimateApprovalApiController;
use App\Http\Controllers\Api\V1\PurchasingApiController;
use App\Http\Controllers\Api\V1\QualityControlApiController;
use App\Http\Controllers\Api\V1\ReportApiController;
use App\Http\Controllers\Api\V1\RoleApiController;
use App\Http\Controllers\Api\V1\ServiceReminderApiController;
use App\Http\Controllers\Api\V1\ServiceWarrantyApiController;
use App\Http\Controllers\Api\V1\SparepartApiController;
use App\Http\Controllers\Api\V1\StockOpnameApiController;
use App\Http\Controllers\Api\V1\StockTransferApiController;
use App\Http\Controllers\Api\V1\TenantApiController;
use App\Http\Controllers\Api\V1\UserApiController;
use App\Http\Controllers\Api\V1\VehicleApiController;
use App\Http\Controllers\Api\V1\VehicleIntegrationApiController;
use App\Http\Controllers\Api\V1\VehicleTypeApiController;
use App\Http\Controllers\Api\V1\WhatsAppApiController;
use App\Http\Controllers\Api\V1\WorkOrderApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function (): void {
    // Public Safe Health Check (Tanpa bocor kredensial/data sensitif)
    Route::get('/health', [HealthCheckApiController::class, 'show']);

    // Public Auth
    Route::post('/auth/login', [AuthApiController::class, 'login'])->middleware('throttle:login');

    // Public Temporary OTP Estimate Approval Link (Rate-Limited)
    Route::prefix('public/estimate-approvals')->middleware('throttle:otp-approval')->group(function (): void {
        Route::get('/{token}', [PublicEstimateApprovalApiController::class, 'show']);
        Route::post('/{token}/verify-otp', [PublicEstimateApprovalApiController::class, 'verifyOtp']);
        Route::post('/{token}/decide', [PublicEstimateApprovalApiController::class, 'decide']);
    });

    // Public Payment Gateway Sandbox Inbound Webhook (HMAC-SHA256 Verified, Replay-Protected & Idempotent)
    Route::post('/webhooks/payment-gateway/sandbox', [PaymentWebhookApiController::class, 'handleSandbox'])
        ->middleware('throttle:webhooks');

    // Public WhatsApp Business Provider Inbound Webhook (HMAC-SHA256 Verified, Replay-Protected & Idempotent)
    Route::post('/webhooks/whatsapp/{provider}', [WhatsAppApiController::class, 'handleWebhook'])
        ->middleware('throttle:webhooks');

    // Authenticated Endpoints
    Route::middleware(['auth:sanctum', 'tenant.context'])->group(function (): void {
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);
        Route::post('/auth/logout-all', [AuthApiController::class, 'logoutAll']);
        Route::get('/auth/me', [AuthApiController::class, 'me']);

        // Audit Logs (Platform atau Tenant sesuai konteks user)
        Route::get('/audit-logs', [AuditLogApiController::class, 'index']);

        // Super Admin Platform Scope
        Route::middleware('platform.admin')->group(function (): void {
            Route::get('/tenants', [TenantApiController::class, 'indexPlatform']);
            Route::post('/tenants', [TenantApiController::class, 'storePlatform']);
            Route::get('/platform/observability', [HealthCheckApiController::class, 'observability']);
            Route::get('/platform/usage', [PlatformMaturityApiController::class, 'usage']);
            Route::get('/platform/feature-flags', [PlatformMaturityApiController::class, 'listFeatureFlags']);
            Route::put('/platform/feature-flags', [PlatformMaturityApiController::class, 'upsertFeatureFlag']);
        });

        // Tenant Scope
        Route::middleware(['tenant.user'])->group(function (): void {
            Route::get('/tenant-files/{uuid}', [TenantApiController::class, 'streamFile']);
        });

        Route::middleware(['tenant.user', 'subscription.writable'])->group(function (): void {
            // Phase 1 Master & Config
            Route::get('/tenant', [TenantApiController::class, 'showOwn']);
            Route::put('/tenant', [TenantApiController::class, 'updateOwn']);

            Route::get('/branches', [BranchApiController::class, 'index']);
            Route::post('/branches', [BranchApiController::class, 'store']);
            Route::get('/branches/{branch}', [BranchApiController::class, 'show']);
            Route::put('/branches/{branch}', [BranchApiController::class, 'update']);
            Route::patch('/branches/{branch}/status', [BranchApiController::class, 'updateStatus']);

            Route::get('/users', [UserApiController::class, 'index']);
            Route::post('/users', [UserApiController::class, 'store']);
            Route::get('/users/{id}', [UserApiController::class, 'show'])->whereNumber('id');
            Route::put('/users/{id}', [UserApiController::class, 'update'])->whereNumber('id');
            Route::delete('/users/{id}', [UserApiController::class, 'destroy'])->whereNumber('id');

            Route::get('/roles', [RoleApiController::class, 'index']);
            Route::post('/roles', [RoleApiController::class, 'store']);
            Route::put('/roles/{id}', [RoleApiController::class, 'update'])->whereNumber('id');

            Route::get('/customers/export', [CustomerApiController::class, 'export']);
            Route::get('/customers', [CustomerApiController::class, 'index']);
            Route::post('/customers', [CustomerApiController::class, 'store']);
            Route::get('/customers/{customer}', [CustomerApiController::class, 'show']);
            Route::put('/customers/{customer}', [CustomerApiController::class, 'update']);

            Route::get('/vehicles/export', [VehicleApiController::class, 'export']);
            Route::get('/vehicles', [VehicleApiController::class, 'index']);
            Route::post('/vehicles', [VehicleApiController::class, 'store']);
            Route::get('/vehicles/{vehicle}', [VehicleApiController::class, 'show']);
            Route::put('/vehicles/{vehicle}', [VehicleApiController::class, 'update']);

            Route::get('/vehicle-types', [VehicleTypeApiController::class, 'index']);
            Route::put('/vehicle-types/{id}/settings', [VehicleTypeApiController::class, 'updateSettings'])->whereNumber('id');

            // Phase 1 Vehicle Integration Foundation
            Route::get('/integrations/vehicles/search', [VehicleIntegrationApiController::class, 'search']);
            Route::get('/integrations/vehicles/{externalId}', [VehicleIntegrationApiController::class, 'detail']);
            Route::post('/integrations/vehicles/{vehicle}/register-request', [VehicleIntegrationApiController::class, 'registerRequest']);
            Route::post('/integrations/vehicles/{vehicle}/odometer-request', [VehicleIntegrationApiController::class, 'odometerRequest']);

            // Phase 2A — Booking, Slot, & DP Payments
            Route::get('/booking-slots', [BookingApiController::class, 'slots']);
            Route::get('/bookings', [BookingApiController::class, 'index']);
            Route::post('/bookings', [BookingApiController::class, 'store']);
            Route::get('/bookings/{booking}', [BookingApiController::class, 'show']);
            Route::post('/bookings/{booking}/confirm', [BookingApiController::class, 'confirm']);
            Route::patch('/bookings/{booking}/reschedule', [BookingApiController::class, 'reschedule']);
            Route::post('/bookings/{booking}/cancel', [BookingApiController::class, 'cancel']);

            Route::get('/dp-settings', [BookingPaymentApiController::class, 'showSettings']);
            Route::put('/dp-settings', [BookingPaymentApiController::class, 'updateSettings']);
            Route::get('/booking-payments', [BookingPaymentApiController::class, 'index']);
            Route::post('/bookings/{booking}/payments', [BookingPaymentApiController::class, 'store']);
            Route::post('/booking-payments/{payment}/verify', [BookingPaymentApiController::class, 'verify']);
            Route::post('/booking-payments/{payment}/refund', [BookingPaymentApiController::class, 'refund']);

            // Phase 2A — Vehicle Check-in & Inspection
            Route::get('/checkins', [CheckinApiController::class, 'index']);
            Route::post('/checkins', [CheckinApiController::class, 'store']);
            Route::get('/checkins/{checkin}', [CheckinApiController::class, 'show']);

            // Phase 2A — Work Order Core
            Route::get('/work-orders', [WorkOrderApiController::class, 'index']);
            Route::post('/work-orders', [WorkOrderApiController::class, 'store']);
            Route::get('/work-orders/{workOrder}', [WorkOrderApiController::class, 'show']);
            Route::post('/work-orders/{workOrder}/transition', [WorkOrderApiController::class, 'transition']);
            Route::post('/work-orders/{workOrder}/items', [WorkOrderApiController::class, 'addItem']);
            Route::post('/work-order-items', [WorkOrderApiController::class, 'addItem']);

            // Phase 2B — Estimation Versioning & Multi-Channel Approval
            Route::get('/estimates', [EstimateApiController::class, 'index']);
            Route::get('/estimates/{estimate}', [EstimateApiController::class, 'show']);
            Route::get('/work-orders/{workOrder}/estimates', [EstimateApiController::class, 'showByWorkOrder']);
            Route::post('/work-orders/{workOrder}/estimates', [EstimateApiController::class, 'store']);
            Route::post('/estimate-versions/{version}/send', [EstimateApiController::class, 'send']);
            Route::post('/estimate-versions/{version}/otp-link', [EstimateApiController::class, 'generateOtpLink']);
            Route::post('/estimate-versions/{version}/decide', [EstimateApiController::class, 'decidePortal']);
            Route::post('/estimate-versions/{version}/manual-decision', [EstimateApiController::class, 'recordManualDecision']);
            Route::post('/mechanic-logs/{workLog}/convert-to-estimate', [EstimateApiController::class, 'convertFinding']);

            // Phase 2B — Mechanic Assignment, Task Execution & Offline Batch Sync
            Route::get('/mechanic-tasks', [MechanicTaskApiController::class, 'index']);
            Route::post('/mechanic-tasks/sync-batch', [MechanicTaskApiController::class, 'syncBatch']);
            Route::post('/work-orders/{workOrder}/mechanic-assignments', [MechanicTaskApiController::class, 'assign']);
            Route::get('/work-orders/{workOrder}/mechanic-logs', [MechanicTaskApiController::class, 'logsByWorkOrder']);
            Route::post('/work-orders/{workOrder}/mechanic-logs', [MechanicTaskApiController::class, 'storeLog']);

            // Phase 2C — Sparepart Master, Branch Inventory, Stock Movements, Reservations, Opname & Transfers
            Route::get('/sparepart-categories', [SparepartApiController::class, 'categories']);
            Route::post('/sparepart-categories', [SparepartApiController::class, 'storeCategory']);
            Route::get('/spareparts', [SparepartApiController::class, 'index']);
            Route::post('/spareparts', [SparepartApiController::class, 'store']);
            Route::get('/spareparts/{sparepart}', [SparepartApiController::class, 'show']);
            Route::put('/spareparts/{sparepart}', [SparepartApiController::class, 'update']);

            Route::get('/inventory', [InventoryApiController::class, 'index']);
            Route::put('/inventory/min-stock', [InventoryApiController::class, 'updateMinStock']);
            Route::post('/inventory/stock-in', [InventoryApiController::class, 'stockIn']);
            Route::post('/inventory/stock-out', [InventoryApiController::class, 'stockOut']);
            Route::get('/stock-movements', [InventoryApiController::class, 'movements']);

            Route::get('/work-orders/{workOrder}/stock-reservations', [InventoryApiController::class, 'reservationsByWorkOrder']);
            Route::post('/work-orders/{workOrder}/stock-reservations', [InventoryApiController::class, 'reserveForWorkOrder']);
            Route::post('/work-orders/{workOrder}/stock-consumptions', [InventoryApiController::class, 'consumeForWorkOrder']);
            Route::post('/stock-reservations/{reservation}/return', [InventoryApiController::class, 'returnFromWorkOrder']);

            Route::get('/stock-opnames', [StockOpnameApiController::class, 'index']);
            Route::post('/stock-opnames', [StockOpnameApiController::class, 'store']);
            Route::get('/stock-opnames/{opname}', [StockOpnameApiController::class, 'show']);
            Route::post('/stock-opnames/{opname}/decide', [StockOpnameApiController::class, 'decide']);

            Route::get('/stock-transfers', [StockTransferApiController::class, 'index']);
            Route::post('/stock-transfers', [StockTransferApiController::class, 'store']);
            Route::get('/stock-transfers/{transfer}', [StockTransferApiController::class, 'show']);
            Route::post('/stock-transfers/{transfer}/receive', [StockTransferApiController::class, 'receive']);

            // Phase 2D — Invoices, DP Allocations, Payments, Refunds, Manager Credit & Void/Reissue
            Route::get('/invoices', [InvoiceApiController::class, 'index']);
            Route::get('/invoices/{invoice}', [InvoiceApiController::class, 'show']);
            Route::get('/work-orders/{workOrder}/invoices', [InvoiceApiController::class, 'byWorkOrder']);
            Route::post('/work-orders/{workOrder}/invoices', [InvoiceApiController::class, 'storeFromWorkOrder']);
            Route::post('/invoices/{invoice}/allocate-dp', [InvoiceApiController::class, 'allocateDp']);
            Route::post('/invoices/{invoice}/payments', [InvoiceApiController::class, 'storePayment']);
            Route::post('/invoices/{invoice}/online-payments', [InvoiceApiController::class, 'createOnlinePayment']);
            Route::post('/invoice-payments/{payment}/refund', [InvoiceApiController::class, 'refundPayment']);
            Route::post('/invoices/{invoice}/approve-credit', [InvoiceApiController::class, 'approveCredit']);
            Route::post('/invoices/{invoice}/void', [InvoiceApiController::class, 'void']);

            // Phase 2E — Quality Control, Handover, Notifications, Fleet Management & Operational Reports
            Route::get('/work-orders/{workOrder}/qc', [QualityControlApiController::class, 'byWorkOrder']);
            Route::post('/work-orders/{workOrder}/qc', [QualityControlApiController::class, 'store']);
            Route::post('/work-orders/{workOrder}/handover', [QualityControlApiController::class, 'handover']);

            Route::get('/notifications', [NotificationApiController::class, 'index']);
            Route::post('/notifications', [NotificationApiController::class, 'store']);
            Route::post('/notifications/{notification}/read', [NotificationApiController::class, 'markRead']);

            Route::get('/fleet-companies', [FleetCompanyApiController::class, 'index']);
            Route::post('/fleet-companies', [FleetCompanyApiController::class, 'store']);
            Route::get('/fleet-companies/{fleetCompany}', [FleetCompanyApiController::class, 'show']);
            Route::put('/fleet-companies/{fleetCompany}', [FleetCompanyApiController::class, 'update']);
            Route::post('/fleet-companies/{fleetCompany}/divisions', [FleetCompanyApiController::class, 'storeDivision']);
            Route::post('/fleet-companies/{fleetCompany}/approval-tiers', [FleetCompanyApiController::class, 'storeApprovalTier']);
            Route::post('/fleet-companies/{fleetCompany}/pics', [FleetCompanyApiController::class, 'upsertPic']);
            Route::post('/fleet-companies/{fleetCompany}/vehicles', [FleetCompanyApiController::class, 'attachVehicle']);
            Route::get('/fleet-companies/{fleetCompany}/monthly-statement', [FleetCompanyApiController::class, 'monthlyStatement']);
            Route::get('/fleet-companies/{fleetCompany}/monthly-statement/export', [FleetCompanyApiController::class, 'exportMonthlyStatement']);
            Route::get('/fleet-companies/{fleetCompany}/vehicle-costs', [FleetCompanyApiController::class, 'vehicleCostReport']);

            Route::get('/reports/summary', [ReportApiController::class, 'summary']);
            Route::get('/reports/sparepart-gross-profit', [ReportApiController::class, 'sparepartGrossProfit']);
            Route::get('/reports/stock-valuation', [ReportApiController::class, 'stockValuation']);
            Route::get('/reports/mechanic-productivity', [ReportApiController::class, 'mechanicProductivity']);
            Route::get('/reports/executive-bi', [ReportApiController::class, 'executiveBi']);
            Route::get('/reports/export', [ReportApiController::class, 'export']);

            // Phase 6D — Unified Fast Lookup (Pelanggan & Kendaraan)
            Route::get('/quick-lookup', [PlatformMaturityApiController::class, 'quickLookup']);

            // Phase 7 — Data & Automation (Feature-Flagged per Tenant)
            Route::get('/v2/stock-forecast', [Phase7AutomationApiController::class, 'stockForecast']);
            Route::get('/v2/stock-forecast/accuracy', [Phase7AutomationApiController::class, 'stockForecastAccuracy']);
            Route::get('/v2/fleet-companies/{fleetCompany}/analytics', [Phase7AutomationApiController::class, 'fleetAnalytics']);
            Route::post('/v2/work-orders/{workOrder}/ai-advisory', [Phase7AutomationApiController::class, 'generateAiAdvisory']);
            Route::post('/v2/ai-advisories/{suggestion}/feedback', [Phase7AutomationApiController::class, 'recordAiFeedback']);
            Route::post('/v2/suppliers/{supplier}/sku-mappings', [Phase7AutomationApiController::class, 'upsertSupplierSkuMapping']);
            Route::post('/v2/purchase-orders/{purchaseOrder}/supplier-sync', [Phase7AutomationApiController::class, 'dispatchPurchaseOrderToSupplier']);
            Route::post('/v2/supplier-order-syncs/{sync}/reconcile', [Phase7AutomationApiController::class, 'reconcileSupplierOrder']);

            // Phase 4B — Service Reminders & Customer Communication Consent
            Route::get('/service-reminders', [ServiceReminderApiController::class, 'index']);
            Route::post('/vehicles/{vehicle}/service-reminders', [ServiceReminderApiController::class, 'storeForVehicle']);
            Route::post('/service-reminders/{reminder}/cancel', [ServiceReminderApiController::class, 'cancel']);
            Route::post('/service-reminders/{reminder}/complete', [ServiceReminderApiController::class, 'complete']);
            Route::post('/service-reminders/process-due', [ServiceReminderApiController::class, 'processDue']);
            Route::put('/customers/{customer}/communication-consent', [ServiceReminderApiController::class, 'updateCustomerConsent']);

            // Phase 2G & Phase 3 — Service History Outbox, Retry & 11-Indicator Pilot Monitoring
            Route::get('/integrations/outbox', [VehicleIntegrationApiController::class, 'outboxIndex']);
            Route::post('/integrations/outbox/{outbox}/retry', [VehicleIntegrationApiController::class, 'retryOutbox']);
            Route::post('/integrations/events/{event}/retry', [VehicleIntegrationApiController::class, 'retryEvent']);
            Route::get('/pilot/monitoring', [VehicleIntegrationApiController::class, 'pilotMonitoring']);

            // Phase 2H & 4A — Purchasing Management (Suppliers, Purchase Orders, Goods Receipts & Low-Stock Alerts)
            Route::get('/inventory/low-stock-alerts', [PurchasingApiController::class, 'lowStockAlerts']);
            Route::get('/suppliers', [PurchasingApiController::class, 'suppliers']);
            Route::post('/suppliers', [PurchasingApiController::class, 'storeSupplier']);
            Route::get('/suppliers/{supplier}', [PurchasingApiController::class, 'showSupplier']);
            Route::put('/suppliers/{supplier}', [PurchasingApiController::class, 'updateSupplier']);
            Route::get('/purchase-orders', [PurchasingApiController::class, 'index']);
            Route::post('/purchase-orders', [PurchasingApiController::class, 'store']);
            Route::get('/purchase-orders/{purchaseOrder}', [PurchasingApiController::class, 'show']);
            Route::post('/purchase-orders/{purchaseOrder}/transition', [PurchasingApiController::class, 'transition']);
            Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchasingApiController::class, 'receive']);
            Route::post('/goods-receipt-items/{goodsReceiptItem}/return', [PurchasingApiController::class, 'returnItem']);

            // Phase 4D — Service Warranty & Rework Claims
            Route::get('/warranty-settings', [ServiceWarrantyApiController::class, 'settings']);
            Route::put('/warranty-settings', [ServiceWarrantyApiController::class, 'updateSettings']);
            Route::get('/warranties', [ServiceWarrantyApiController::class, 'index']);
            Route::get('/warranties/summary', [ServiceWarrantyApiController::class, 'summary']);
            Route::post('/work-orders/{workOrder}/warranties', [ServiceWarrantyApiController::class, 'storeForWorkOrder']);
            Route::post('/warranties/{warranty}/claims', [ServiceWarrantyApiController::class, 'submitClaim']);
            Route::post('/warranty-claims/{claim}/inspect', [ServiceWarrantyApiController::class, 'inspectClaim']);
            Route::post('/warranty-claims/{claim}/decide', [ServiceWarrantyApiController::class, 'decideClaim']);
            Route::post('/warranty-claims/{claim}/rework-work-order', [ServiceWarrantyApiController::class, 'createReworkWorkOrder']);

            // Phase 4E — Automatic WhatsApp Business API Adapter, Queue & Templates
            Route::get('/whatsapp/settings', [WhatsAppApiController::class, 'settings']);
            Route::put('/whatsapp/settings', [WhatsAppApiController::class, 'updateSettings']);
            Route::post('/whatsapp/templates', [WhatsAppApiController::class, 'upsertTemplate']);
            Route::get('/whatsapp/messages', [WhatsAppApiController::class, 'outboundIndex']);
            Route::post('/whatsapp/messages', [WhatsAppApiController::class, 'enqueue']);
            Route::post('/whatsapp/messages/{message}/retry', [WhatsAppApiController::class, 'retry']);
        });
    });
});
