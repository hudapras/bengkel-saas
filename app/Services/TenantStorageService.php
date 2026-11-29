<?php

namespace App\Services;

use App\Exceptions\TenantIsolationViolationException;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\CheckinPhoto;
use App\Models\Invoice;
use App\Models\MechanicWorkLog;
use App\Models\Payment;
use App\Models\QualityControl;
use App\Models\QualityControlItem;
use App\Models\TenantFile;
use App\Models\User;
use App\Models\VehicleCheckin;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantStorageService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function storeUploadedFile(UploadedFile $file, string $category): TenantFile
    {
        $tenant = $this->tenantContext->tenant();
        if (! $tenant) {
            throw new TenantIsolationViolationException('Penyimpanan berkas memerlukan konteks tenant aktif.');
        }

        $disk = (string) config('bms.private_disk', 'local');
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $filename = Str::uuid7().'.'.$extension;
        $directory = "tenants/{$tenant->uuid}/{$category}";

        $storedPath = $file->storeAs($directory, $filename, ['disk' => $disk]);
        if ($storedPath === false) {
            $this->auditLogger->log(
                action: 'file.upload_failed',
                module: 'files',
                newValues: [
                    'category' => $category,
                    'original_name' => $file->getClientOriginalName(),
                ],
            );

            throw new \RuntimeException('Gagal menyimpan berkas ke media penyimpanan privat.');
        }

        $tenantFile = TenantFile::query()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $this->tenantContext->branchId(),
            'uploaded_by' => $this->tenantContext->user()?->id,
            'category' => $category,
            'disk' => $disk,
            'path' => $storedPath,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            'size_bytes' => $file->getSize() ?: 0,
        ]);

        $this->auditLogger->log(
            action: 'file.uploaded',
            module: 'files',
            entity: $tenantFile,
            newValues: [
                'category' => $category,
                'original_name' => $tenantFile->original_name,
            ],
        );

        return $tenantFile;
    }

    public function streamTenantFile(string $uuid): StreamedResponse
    {
        $tenantId = $this->tenantContext->tenantId();
        if ($tenantId === null) {
            throw new TenantIsolationViolationException('Akses berkas ditolak tanpa konteks tenant.');
        }

        $tenantFile = TenantFile::withoutTenantScope()->where('uuid', $uuid)->firstOrFail();

        if ((int) $tenantFile->tenant_id !== $tenantId) {
            throw new TenantIsolationViolationException('Akses berkas lintas-tenant diblokir.');
        }

        $actor = $this->tenantContext->user();
        if ($actor && ! $this->canUserAccessTenantFile($actor, $tenantFile)) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka berkas atau foto ini.');
        }

        if (! Storage::disk($tenantFile->disk)->exists($tenantFile->path)) {
            abort(404, 'Berkas tidak ditemukan di penyimpanan.');
        }

        return Storage::disk($tenantFile->disk)->response(
            $tenantFile->path,
            $tenantFile->original_name,
            ['Content-Type' => $tenantFile->mime_type]
        );
    }

    private function canUserAccessTenantFile(User $user, TenantFile $file): bool
    {
        if ($file->category === 'logo' || $user->isOwner() || $user->isSuperAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            $custId = $user->customer_id;
            if (! $custId) {
                return false;
            }
            if ((int) $file->uploaded_by === (int) $user->id) {
                return true;
            }

            $myBookingIds = Booking::withoutGlobalScopes()->where('customer_id', $custId)->select('id');
            $myInvoiceIds = Invoice::withoutGlobalScopes()->where('customer_id', $custId)->select('id');
            $myCheckinIds = VehicleCheckin::withoutGlobalScopes()->where('customer_id', $custId)->select('id');
            $myWoIds = WorkOrder::withoutGlobalScopes()->where('customer_id', $custId)->select('id');

            return BookingPayment::withoutGlobalScopes()->where('proof_tenant_file_id', $file->id)->whereIn('booking_id', $myBookingIds)->exists()
                || Payment::withoutGlobalScopes()->where('proof_tenant_file_id', $file->id)->whereIn('invoice_id', $myInvoiceIds)->exists()
                || CheckinPhoto::withoutGlobalScopes()->where('tenant_file_id', $file->id)->whereIn('vehicle_checkin_id', $myCheckinIds)->exists()
                || MechanicWorkLog::withoutGlobalScopes()->where('photo_tenant_file_id', $file->id)->whereIn('work_order_id', $myWoIds)->exists()
                || QualityControl::withoutGlobalScopes()->where('photo_tenant_file_id', $file->id)->whereIn('work_order_id', $myWoIds)->exists()
                || QualityControlItem::withoutGlobalScopes()->where('photo_tenant_file_id', $file->id)->whereIn('quality_control_id', QualityControl::withoutGlobalScopes()->whereIn('work_order_id', $myWoIds)->select('id'))->exists()
                || WorkOrderAttachment::withoutGlobalScopes()->where('tenant_file_id', $file->id)->whereIn('work_order_id', $myWoIds)->exists();
        }

        if ($user->isFleetManager()) {
            $fleetId = $user->fleet_company_id;
            if (! $fleetId) {
                return false;
            }
            if ((int) $file->uploaded_by === (int) $user->id) {
                return true;
            }

            $fleetBookingIds = Booking::withoutGlobalScopes()->where('fleet_company_id', $fleetId)->select('id');
            $fleetInvoiceIds = Invoice::withoutGlobalScopes()->where('fleet_company_id', $fleetId)->select('id');
            $fleetWoIds = WorkOrder::withoutGlobalScopes()->where('fleet_company_id', $fleetId)->select('id');
            $fleetCheckinIds = WorkOrder::withoutGlobalScopes()->where('fleet_company_id', $fleetId)->whereNotNull('vehicle_checkin_id')->select('vehicle_checkin_id');

            return BookingPayment::withoutGlobalScopes()->where('proof_tenant_file_id', $file->id)->whereIn('booking_id', $fleetBookingIds)->exists()
                || Payment::withoutGlobalScopes()->where('proof_tenant_file_id', $file->id)->whereIn('invoice_id', $fleetInvoiceIds)->exists()
                || CheckinPhoto::withoutGlobalScopes()->where('tenant_file_id', $file->id)->whereIn('vehicle_checkin_id', $fleetCheckinIds)->exists()
                || MechanicWorkLog::withoutGlobalScopes()->where('photo_tenant_file_id', $file->id)->whereIn('work_order_id', $fleetWoIds)->exists()
                || QualityControl::withoutGlobalScopes()->where('photo_tenant_file_id', $file->id)->whereIn('work_order_id', $fleetWoIds)->exists()
                || QualityControlItem::withoutGlobalScopes()->where('photo_tenant_file_id', $file->id)->whereIn('quality_control_id', QualityControl::withoutGlobalScopes()->whereIn('work_order_id', $fleetWoIds)->select('id'))->exists()
                || WorkOrderAttachment::withoutGlobalScopes()->where('tenant_file_id', $file->id)->whereIn('work_order_id', $fleetWoIds)->exists();
        }

        if ($file->branch_id !== null && ! $user->canAccessBranch((int) $file->branch_id)) {
            return false;
        }

        if ($user->isPureMechanic() && in_array($file->category, ['dp_transfer_proof', 'invoice_payment_proof'], true)) {
            return false;
        }

        return true;
    }

    /**
     * Ekspor data ke format CSV kompatibel Excel yang dijamin terisolasi per tenant.
     *
     * @param  list<string>  $headers
     * @param  iterable<int, list<scalar|null>>  $rows
     */
    public function streamCsvExport(string $module, string $baseFilename, array $headers, iterable $rows): StreamedResponse
    {
        $tenant = $this->tenantContext->tenant();
        if (! $tenant) {
            throw new TenantIsolationViolationException('Ekspor data memerlukan konteks tenant aktif.');
        }

        $safeFilename = $tenant->slug.'-'.$baseFilename.'-'.now()->format('Ymd-His').'.csv';

        $this->auditLogger->log(
            action: 'export.downloaded',
            module: $module,
            newValues: ['filename' => $safeFilename],
        );

        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM agar Microsoft Excel membaca karakter Indonesia dengan rapi
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $safeFilename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
