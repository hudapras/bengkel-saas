<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SaveCustomerRequest;
use App\Models\Customer;
use App\Models\TenantVehicleType;
use App\Services\CustomerService;
use App\Services\TenantStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerWebController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService,
        private readonly TenantStorageService $storageService,
    ) {}

    public function index(Request $request): View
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
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('customer_code', 'like', "%{$search}%"));
        }

        if ($type = $request->query('customer_type')) {
            $query->where('customer_type', $type);
        }

        $customers = $query->latest('id')->paginate(15)->withQueryString();

        return view('customers.index', compact('customers'));
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        $customer = $this->customerService->createCustomer($request->validated());

        return redirect()->route('customers.show', $customer)->with('status', "Pelanggan '{$customer->name}' berhasil ditambahkan.");
    }

    public function show(Customer $customer): View
    {
        $this->authorize('view', $customer);
        $customer->load('vehicles.vehicleType');

        $enabledVehicleTypes = TenantVehicleType::query()
            ->with('vehicleType')
            ->where('is_enabled', true)
            ->get();

        return view('customers.show', compact('customer', 'enabledVehicleTypes'));
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->customerService->updateCustomer($customer, $request->validated());

        return back()->with('status', 'Data pelanggan berhasil diperbarui.');
    }

    public function export(Request $request): StreamedResponse
    {
        if (! $request->user()?->hasPermissionTo('customers.view') && ! $request->user()?->hasPermissionTo('reports.view')) {
            abort(403);
        }

        $customers = Customer::query()->orderBy('customer_code')->get();
        $rows = $customers->map(fn (Customer $c) => [
            $c->customer_code,
            $c->customer_type === 'company' ? 'Perusahaan' : 'Perorangan',
            $c->name,
            $c->phone,
            $c->email,
            $c->city,
            $c->status,
        ]);

        return $this->storageService->streamCsvExport(
            'customers',
            'data-pelanggan',
            ['Kode', 'Jenis Pelanggan', 'Nama', 'Telepon', 'Email', 'Kota', 'Status'],
            $rows
        );
    }
}
