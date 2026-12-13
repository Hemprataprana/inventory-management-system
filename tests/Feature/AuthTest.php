<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    public function test_registration_creates_a_pending_store_user_and_ignores_a_requested_role(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Rahul', 'email' => 'rahul@example.com',
            'password' => 'Store@12345', 'password_confirmation' => 'Store@12345',
            'role' => 'admin', 'status' => 'approved',     // must be ignored
        ])->assertCreated()->assertJsonPath('user.status', 'pending');
        $this->assertDatabaseHas('users', ['email' => 'rahul@example.com', 'role' => 'store', 'status' => 'pending']);
    }

    public function test_registration_validates_input(): void
    {
        $this->postJson('/api/auth/register', ['name' => '', 'email' => 'not-an-email', 'password' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_pending_rejected_and_blocked_users_cannot_sign_in(): void
    {
        foreach (['pending' => 'awaiting', 'blocked' => 'blocked'] as $status => $word) {
            $user = $this->makeStoreUser(null, $status);
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Store@12345'])
                ->assertForbidden()
                ->assertJsonFragment(['message' => $this->messageContaining($word, $status)]);
        }
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = $this->makeStoreUser();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnauthorized();
    }

    public function test_approved_user_signs_in_and_receives_a_token(): void
    {
        $user = $this->makeStoreUser();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Store@12345'])
            ->assertOk()
            ->assertJsonStructure(['access_token', 'expires_in', 'user' => ['id', 'role', 'store_id']]);
    }

    public function test_admin_approval_lets_a_pending_user_sign_in(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $pending = User::create([
            'name' => 'Pending', 'email' => 'pending@example.com', 'password' => 'Store@12345',
            'role' => 'store', 'status' => 'pending',
        ]);
        $this->asUser($admin)->postJson("/api/admin/users/{$pending->id}/approve", ['store_id' => $store->id])
            ->assertOk()->assertJsonPath('user.status', 'approved');
        $this->asGuest()->postJson('/api/auth/login', ['email' => 'pending@example.com', 'password' => 'Store@12345'])
            ->assertOk();
    }

    public function test_store_users_cannot_use_admin_routes(): void
    {
        $this->asUser($this->makeStoreUser())->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_admins_cannot_use_store_routes(): void
    {
        $this->asUser($this->makeAdmin())->getJson('/api/store/dashboard')->assertForbidden();
    }

    public function test_requests_without_a_token_are_rejected(): void
    {
        $this->getJson('/api/admin/users')->assertUnauthorized();
        $this->getJson('/api/store/dashboard')->assertUnauthorized();
    }

    public function test_blocking_a_user_cuts_off_the_existing_token_at_once(): void
    {
        $user = $this->makeStoreUser();
        $this->asUser($user)->getJson('/api/store/ping')->assertOk();
        $user->update(['status' => 'blocked']);
        $this->asUser($user)->getJson('/api/store/ping')->assertForbidden();
    }

    public function test_deactivating_a_store_locks_out_its_users(): void
    {
        $store = $this->makeStore();
        $user = $this->makeStoreUser($store);
        $this->asUser($user)->getJson('/api/store/ping')->assertOk();
        $store->update(['is_active' => false]);
        $this->asUser($user)->getJson('/api/store/ping')->assertForbidden();
    }

    public function test_changing_the_password_signs_out_other_devices(): void
    {
        $user = $this->makeStoreUser();
        $oldToken = JWTAuth::fromUser($user);
        $response = $this->withToken($oldToken)->postJson('/api/profile/password', [
            'current_password' => 'Store@12345',
            'password' => 'NewPass@456',
            'password_confirmation' => 'NewPass@456',
        ])->assertOk();
        $newToken = $response->json('access_token');
        $this->withToken($oldToken)->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Your session is no longer valid. Please sign in again.');
        $this->withToken($newToken)->getJson('/api/auth/me')->assertOk();
    }

    public function test_password_change_needs_the_correct_current_password(): void
    {
        $user = $this->makeStoreUser();
        $this->asUser($user)->postJson('/api/profile/password', [
            'current_password' => 'not-my-password',
            'password' => 'NewPass@456',
            'password_confirmation' => 'NewPass@456',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
    }

    private function messageContaining(string $word, string $status): string
    {
        return $status === 'pending'
            ? 'Your account is awaiting admin approval.'
            : 'Your account has been blocked. Please contact the admin.';
    }
}