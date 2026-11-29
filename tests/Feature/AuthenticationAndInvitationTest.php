<?php

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthenticationAndInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_api_login_me_and_logout_flow_works_and_records_audit_logs(): void
    {
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@majujaya.demo.test',
            'password' => 'Password123!',
            'device_name' => 'phpunit-suite',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'user' => ['id', 'email', 'roles'], 'tenant' => ['id', 'slug']],
            ]);

        $token = $loginResponse->json('data.token');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login',
            'module' => 'auth',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'owner@majujaya.demo.test');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.logout',
            'module' => 'auth',
        ]);

        // Refresh application auth guard state to verify revoked token returns 401
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_wrong_password_and_invalid_token_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@majujaya.demo.test',
            'password' => 'SalahPassword!',
        ])->assertStatus(422);

        $this->assertTrue(AuditLog::query()->where('action', 'auth.login_failed')->exists());

        $this->withHeader('Authorization', 'Bearer invalid-token-12345')
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_inactive_user_and_suspended_tenant_cannot_login(): void
    {
        $mechanic = User::query()->where('email', 'mechanic@majujaya.demo.test')->firstOrFail();
        $mechanic->update(['status' => 'inactive']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'mechanic@majujaya.demo.test',
            'password' => 'Password123!',
        ])->assertStatus(422);

        $ownerB = User::query()->where('email', 'owner@sentosamotor.demo.test')->firstOrFail();
        $ownerB->tenant->update(['status' => TenantStatus::Suspended->value]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@sentosamotor.demo.test',
            'password' => 'Password123!',
        ])->assertStatus(422);
    }

    public function test_user_invitation_flow_creates_active_user_and_blocks_reuse(): void
    {
        Mail::fake();

        $owner = User::query()->where('email', 'owner@majujaya.demo.test')->firstOrFail();
        $saRole = Role::query()->where('tenant_id', $owner->tenant_id)->where('slug', 'service_advisor')->firstOrFail();
        $branch = Branch::withoutTenantScope()->where('tenant_id', $owner->tenant_id)->firstOrFail();

        $response = $this->actingAs($owner)->post('/users/invite', [
            'name' => 'Staf Baru Undangan',
            'email' => 'stafbaru@majujaya.demo.test',
            'role_id' => $saRole->id,
            'branch_ids' => [$branch->id],
        ]);

        $response->assertRedirect();
        $inviteUrl = session('invitation_link');
        $this->assertNotEmpty($inviteUrl);

        $token = basename((string) parse_url((string) $inviteUrl, PHP_URL_PATH));

        auth()->logout();

        $acceptResponse = $this->post("/invitations/{$token}", [
            'password' => 'SandiAman99!',
            'password_confirmation' => 'SandiAman99!',
        ]);

        $acceptResponse->assertRedirect(route('dashboard'));

        $createdUser = User::query()->where('email', 'stafbaru@majujaya.demo.test')->first();
        $this->assertNotNull($createdUser);
        $this->assertSame('active', $createdUser->status);
        $this->assertTrue(Hash::check('SandiAman99!', $createdUser->password));
        $this->assertTrue($createdUser->hasRole('service_advisor'));

        auth()->logout();

        // Penggunaan ulang token yang sama harus ditolak
        $this->post("/invitations/{$token}", [
            'password' => 'SandiAman99!',
            'password_confirmation' => 'SandiAman99!',
        ])->assertSessionHasErrors('token');
    }
}
