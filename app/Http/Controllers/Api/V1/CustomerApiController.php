<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Customer\SaveCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\CustomerService;
use App\Services\TenantStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerApiController extends ApiController
{
    public function __construct(
        private readonly CustomerService $customerService,
        private readonly TenantStorageService $storageService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $user = $request->user();
        $query = Customer::query()->withCount('vehicles');

        if ($user->isCustomer()) {
            $query->whereKey($user->customer_id ?? 0);
        } elseif ($user->isFleetManager()) {
            $query->where('fleet_company_id', $user->fleet_company_id ?? 0);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('customer_code', 'like', "%{$search}%");
            });
        }

        if ($type = $request->query('customer_type')) {
            $query->where('customer_type', $type);
        }

        $paginator = $query->latest('id')->paginate((int) $request->query('per_page', 15));

        return $this->paginated(CustomerResource::collection($paginator), $paginator, 'Daftar pelanggan berhasil dimuat.');
    }

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        $customer = $this->customerService->createCustomer($request->validated());

        return $this->success(new CustomerResource($customer), 'Pelanggan berhasil ditambahkan.', 201);
    }

    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        return $this->success(new CustomerResource($customer->load('vehicles.vehicleType')), 'Detail pelanggan berhasil dimuat.');
    }

    public function update(SaveCustomerRequest $request, Customer $customer): JsonResponse
    {
        $updated = $this->customerService->updateCustomer($customer, $request->validated());

        return $this->success(new CustomerResource($updated), 'Data pelanggan berhasil diperbarui.');
    }

    public function export(Request $request): StreamedResponse
    {
        if (! $request->user()?->hasPermissionTo('customers.view') && ! $request->user()?->hasPermissionTo('reports.view')) {
            abort(403, 'Anda tidak memiliki izin mengekspor data pelanggan.');
        }

        $customers = Customer::query()->orderBy('customer_code')->get();
        $rows = $customers->map(fn (Customer $c) => [
            $c->customer_code,
            $c->customer_type,
            $c->name,
            $c->phone,
            $c->email,
            $c->city,
            $c->status,
        ]);

        return $this->storageService->streamCsvExport(
            'customers',
            'pelanggan',
            ['Kode Pelanggan', 'Jenis', 'Nama', 'Telepon', 'Email', 'Kota', 'Status'],
            $rows
        );
    }
}
