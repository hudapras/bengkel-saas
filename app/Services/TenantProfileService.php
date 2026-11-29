<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Http\UploadedFile;

class TenantProfileService
{
    public function __construct(
        private readonly TenantStorageService $storageService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(Tenant $tenant, array $data, ?UploadedFile $logoFile = null): Tenant
    {
        $oldValues = $tenant->only([
            'name',
            'business_name',
            'owner_name',
            'npwp',
            'email',
            'phone',
            'whatsapp_number',
            'tax_percentage',
            'timezone',
            'vehicle_integration_enabled',
        ]);

        $logoUuid = $tenant->logo;
        if ($logoFile) {
            $stored = $this->storageService->storeUploadedFile($logoFile, 'logo');
            $logoUuid = $stored->uuid;
        }

        $tenant->update([
            'name' => $data['name'] ?? $tenant->name,
            'business_name' => array_key_exists('business_name', $data) ? $data['business_name'] : $tenant->business_name,
            'owner_name' => $data['owner_name'] ?? $tenant->owner_name,
            'npwp' => array_key_exists('npwp', $data) ? $data['npwp'] : $tenant->npwp,
            'email' => $data['email'] ?? $tenant->email,
            'phone' => array_key_exists('phone', $data) ? $data['phone'] : $tenant->phone,
            'whatsapp_number' => array_key_exists('whatsapp_number', $data) ? $data['whatsapp_number'] : $tenant->whatsapp_number,
            'address' => array_key_exists('address', $data) ? $data['address'] : $tenant->address,
            'logo' => $logoUuid,
            'tax_percentage' => isset($data['tax_percentage']) ? (float) $data['tax_percentage'] : $tenant->tax_percentage,
            'timezone' => $data['timezone'] ?? $tenant->timezone,
            'vehicle_integration_enabled' => array_key_exists('vehicle_integration_enabled', $data)
                ? (bool) $data['vehicle_integration_enabled']
                : $tenant->vehicle_integration_enabled,
        ]);

        $this->auditLogger->log(
            action: 'tenant.profile_updated',
            module: 'tenant_profile',
            entity: $tenant,
            oldValues: $oldValues,
            newValues: $tenant->only([
                'name',
                'business_name',
                'owner_name',
                'npwp',
                'email',
                'phone',
                'whatsapp_number',
                'tax_percentage',
                'timezone',
                'vehicle_integration_enabled',
            ]),
        );

        return $tenant->refresh();
    }
}
