<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Support\TenantContext;
use Database\Seeders\CoreFoundationSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseAndSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_migrations_and_database_seeder_run_cleanly_with_two_tenants(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ctx = app(TenantContext::class);

        $this->assertSame(3, VehicleType::query()->count());
        $this->assertSame(3, SubscriptionPlan::query()->count());
        $this->assertGreaterThanOrEqual(20, Permission::query()->count());
        $this->assertSame(2, Tenant::query()->count());

        $superAdmin = User::query()->where('email', 'superadmin@bms-demo.test')->first();
        $this->assertNotNull($superAdmin);
        $this->assertTrue($superAdmin->isSuperAdmin());

        $ctx->withoutScope(function (): void {
            $this->assertSame(3, Branch::withoutTenantScope()->count());
            $this->assertSame(3, Customer::withoutTenantScope()->count());
            $this->assertSame(4, Vehicle::withoutTenantScope()->count());
            $this->assertGreaterThanOrEqual(17, Role::query()->count()); // 1 platform + 8x2 tenant
        });
    }

    public function test_demo_seeder_refuses_to_seed_default_credentials_in_production(): void
    {
        $this->seed(CoreFoundationSeeder::class);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            app(DemoDataSeeder::class)->run();
            $this->assertSame(0, Tenant::query()->count());
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
