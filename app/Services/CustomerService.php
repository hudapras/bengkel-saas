<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\FleetCompany;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCustomer(array $data): Customer
    {
        return DB::transaction(function () use ($data): Customer {
            $customerCode = ! empty($data['customer_code'])
                ? strtoupper(trim((string) $data['customer_code']))
                : $this->generateNextCode();

            $customerType = $data['customer_type'] ?? 'individual';
            $fleetCompanyId = $data['fleet_company_id'] ?? null;

            if ($customerType === 'company' && ! $fleetCompanyId) {
                $fleet = FleetCompany::query()->create([
                    'code' => 'FLT-'.strtoupper(substr(md5($customerCode.microtime()), 0, 6)),
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'],
                    'address' => $data['address'] ?? null,
                    'status' => 'active',
                ]);
                $fleetCompanyId = $fleet->id;
            }

            $customer = Customer::query()->create([
                'branch_id' => $this->tenantContext->branchId(),
                'fleet_company_id' => $fleetCompanyId,
                'customer_code' => $customerCode,
                'customer_type' => $customerType,
                'name' => $data['name'],
                'phone' => trim((string) $data['phone']),
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $data['status'] ?? 'active',
                'pdp_consent_at' => now(),
            ]);

            $this->auditLogger->log(
                action: 'customer.created',
                module: 'customers',
                entity: $customer,
                newValues: $customer->only(['customer_code', 'customer_type', 'name', 'phone', 'city', 'status']),
            );

            return $customer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateCustomer(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            $oldValues = $customer->only(['customer_type', 'name', 'phone', 'email', 'city', 'status']);

            $customer->update([
                'customer_type' => $data['customer_type'] ?? $customer->customer_type,
                'name' => $data['name'] ?? $customer->name,
                'phone' => isset($data['phone']) ? trim((string) $data['phone']) : $customer->phone,
                'email' => array_key_exists('email', $data) ? $data['email'] : $customer->email,
                'address' => array_key_exists('address', $data) ? $data['address'] : $customer->address,
                'city' => array_key_exists('city', $data) ? $data['city'] : $customer->city,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $customer->notes,
                'status' => $data['status'] ?? $customer->status,
            ]);

            $this->auditLogger->log(
                action: 'customer.updated',
                module: 'customers',
                entity: $customer,
                oldValues: $oldValues,
                newValues: $customer->only(['customer_type', 'name', 'phone', 'email', 'city', 'status']),
            );

            return $customer->refresh();
        });
    }

    private function generateNextCode(): string
    {
        $tenantId = $this->tenantContext->tenantId();
        $count = Customer::withTrashed()->where('tenant_id', $tenantId)->lockForUpdate()->count();

        do {
            $count++;
            $candidate = sprintf('CUST-%04d', $count);
        } while (Customer::withTrashed()->where('tenant_id', $tenantId)->where('customer_code', $candidate)->exists());

        return $candidate;
    }
}
