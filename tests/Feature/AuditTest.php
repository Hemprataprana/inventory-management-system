<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuditTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    public function test_a_successful_change_is_logged_with_who_and_what(): void
    {
        $admin = $this->makeAdmin();

        $this->asUser($admin)->postJson('/api/admin/stores', ['name' => 'Noida Store', 'code' => 'ST-NOI', 'is_active' => true])
            ->assertCreated();

        $log = AuditLog::where('action', 'store.create')->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('admin', $log->user_role);
        $this->assertStringContainsString('Noida Store', $log->description);
    }

    public function test_stock_operations_record_the_product_and_the_quantity(): void
    {
        $admin = $this->makeAdmin();
        $product = $this->makeProduct();

        $this->asUser($admin)->postJson('/api/admin/warehouse/receive', ['product_id' => $product->id, 'quantity' => 25])
            ->assertCreated();

        $log = AuditLog::where('action', 'warehouse.receive')->first();

        $this->assertStringContainsString($product->name, $log->description);
        $this->assertStringContainsString('x 25', $log->description);
    }

    public function test_failed_requests_are_not_logged_as_changes(): void
    {
        $this->asUser($this->makeAdmin())->postJson('/api/admin/stores', [])->assertUnprocessable();

        $this->assertDatabaseMissing('audit_logs', ['action' => 'store.create']);
    }

    public function test_reading_data_is_not_logged(): void
    {
        $this->asUser($this->makeAdmin())->getJson('/api/admin/stores')->assertOk();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_a_failed_sign_in_is_logged_without_a_user(): void
    {
        $user = $this->makeStoreUser();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertUnauthorized();

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed', 'user_id' => null, 'subject_id' => (string) $user->id]);
    }

    public function test_a_successful_sign_in_is_logged(): void
    {
        $user = $this->makeStoreUser();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Store@12345'])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_passwords_never_reach_the_audit_log(): void
    {
        $user = $this->makeStoreUser();

        $this->withToken(JWTAuth::fromUser($user))->postJson('/api/profile/password', [
            'current_password' => 'Store@12345', 'password' => 'NewPass@456', 'password_confirmation' => 'NewPass@456',
        ])->assertOk();

        $this->asGuest()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-pass-999']);

        $everything = AuditLog::all()->toJson();

        foreach (['NewPass@456', 'Store@12345', 'wrong-pass-999'] as $secret) {
            $this->assertStringNotContainsString($secret, $everything);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.password']);
    }

    public function test_the_audit_log_is_admin_only(): void
    {
        $this->asUser($this->makeStoreUser())->getJson('/api/admin/audit-logs')->assertForbidden();
        $this->asUser($this->makeAdmin())->getJson('/api/admin/audit-logs')->assertOk();
    }
}