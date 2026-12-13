<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;

class AllocationTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    /** @param array<int, array{0: Product, 1: int}> $lines */
    private function allocate(User $admin, Store $store, array $lines)
    {
        return $this->asUser($admin)->postJson('/api/admin/allocations', [
            'store_id' => $store->id,
            'items'    => collect($lines)->map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1]])->all(),
        ]);
    }

    public function test_creating_an_allocation_takes_stock_out_of_the_warehouse_and_leaves_it_pending(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $product = $this->makeProduct(100);

        $response = $this->allocate($admin, $store, [[$product, 30]])->assertCreated();

        $this->assertSame(70, $this->warehouseQty($product));
        $this->assertSame(0, $this->storeQty($store, $product));   // not in the store until it confirms
        $this->assertDatabaseHas('allocations', ['id' => $response->json('data.id'), 'store_id' => $store->id, 'status' => 'pending']);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'allocate', 'direction' => 'out', 'quantity' => 30, 'balance_after' => 70,
        ]);
    }

    public function test_an_allocation_is_all_or_nothing(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $enough = $this->makeProduct(10);
        $short = $this->makeProduct(3);

        $response = $this->allocate($admin, $store, [[$enough, 5], [$short, 10]])->assertUnprocessable();

        $this->assertStringContainsString($short->name, $response->json('message'));
        $this->assertSame(10, $this->warehouseQty($enough));    // the first line was rolled back too
        $this->assertSame(3, $this->warehouseQty($short));
        $this->assertDatabaseCount('allocations', 0);
        $this->assertDatabaseCount('allocation_items', 0);
        $this->assertDatabaseCount('stock_movements', 2);       // the two purchases only
    }

    public function test_an_inactive_store_cannot_receive_an_allocation(): void
    {
        $store = $this->makeStore(['is_active' => false]);
        $product = $this->makeProduct(10);

        $this->allocate($this->makeAdmin(), $store, [[$product, 1]])->assertUnprocessable();

        $this->assertSame(10, $this->warehouseQty($product));
    }

    public function test_an_inactive_product_cannot_be_allocated(): void
    {
        $store = $this->makeStore();
        $product = $this->makeProduct(10, ['is_active' => false]);

        $this->allocate($this->makeAdmin(), $store, [[$product, 1]])->assertUnprocessable();
    }

    public function test_the_store_confirming_receipt_moves_the_stock_into_the_store(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $storeUser = $this->makeStoreUser($store);
        $product = $this->makeProduct(100);

        $id = $this->allocate($admin, $store, [[$product, 30]])->json('data.id');

        $this->asUser($storeUser)->postJson("/api/store/allocations/{$id}/receive")->assertOk();

        $this->assertSame(30, $this->storeQty($store, $product));
        $this->assertSame(70, $this->warehouseQty($product));
        $this->assertDatabaseHas('allocations', ['id' => $id, 'status' => 'received']);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'store_id' => $store->id, 'type' => 'receive', 'direction' => 'in', 'balance_after' => 30,
        ]);
    }

    public function test_an_allocation_cannot_be_received_twice(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $storeUser = $this->makeStoreUser($store);
        $product = $this->makeProduct(100);

        $id = $this->allocate($admin, $store, [[$product, 30]])->json('data.id');

        $this->asUser($storeUser)->postJson("/api/store/allocations/{$id}/receive")->assertOk();
        $this->asUser($storeUser)->postJson("/api/store/allocations/{$id}/receive")
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => 'This allocation is already received.']);

        $this->assertSame(30, $this->storeQty($store, $product));   // not 60
    }

    public function test_a_store_cannot_see_or_receive_another_stores_allocation(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $intruder = $this->makeStoreUser($this->makeStore());
        $product = $this->makeProduct(100);

        $id = $this->allocate($admin, $store, [[$product, 30]])->json('data.id');

        $this->asUser($intruder)->getJson("/api/store/allocations/{$id}")->assertNotFound();
        $this->asUser($intruder)->postJson("/api/store/allocations/{$id}/receive")->assertNotFound();

        $this->assertSame('pending', Allocation::find($id)->status);
    }

    public function test_cancelling_returns_the_stock_and_blocks_a_later_receipt(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $storeUser = $this->makeStoreUser($store);
        $product = $this->makeProduct(100);

        $id = $this->allocate($admin, $store, [[$product, 30]])->json('data.id');

        $this->asUser($admin)->postJson("/api/admin/allocations/{$id}/cancel", ['reason' => 'Wrong store'])->assertOk();

        $this->assertSame(100, $this->warehouseQty($product));
        $this->assertDatabaseHas('allocations', ['id' => $id, 'status' => 'cancelled', 'status_note' => 'Wrong store']);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'type' => 'return', 'direction' => 'in', 'quantity' => 30]);

        $this->asUser($storeUser)->postJson("/api/store/allocations/{$id}/receive")->assertUnprocessable();
        $this->assertSame(0, $this->storeQty($store, $product));
    }

    public function test_the_store_can_reject_an_allocation_and_the_stock_goes_back(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $storeUser = $this->makeStoreUser($store);
        $product = $this->makeProduct(100);

        $id = $this->allocate($admin, $store, [[$product, 30]])->json('data.id');

        $this->asUser($storeUser)->postJson("/api/store/allocations/{$id}/reject", ['reason' => 'Wrong items'])->assertOk();

        $this->assertSame(100, $this->warehouseQty($product));
        $this->assertDatabaseHas('allocations', ['id' => $id, 'status' => 'rejected']);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $id = $this->allocate($admin, $store, [[$this->makeProduct(10), 1]])->json('data.id');

        $this->asUser($this->makeStoreUser($store))->postJson("/api/store/allocations/{$id}/reject", [])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_store_users_cannot_create_allocations(): void
    {
        $store = $this->makeStore();

        $this->asUser($this->makeStoreUser($store))->postJson('/api/admin/allocations', [
            'store_id' => $store->id, 'items' => [['product_id' => $this->makeProduct(10)->id, 'quantity' => 1]],
        ])->assertForbidden();
    }

    public function test_a_product_in_a_pending_allocation_cannot_be_deleted(): void
    {
        $admin = $this->makeAdmin();
        $store = $this->makeStore();
        $product = $this->makeProduct(10);

        $this->allocate($admin, $store, [[$product, 10]])->assertCreated();   // warehouse stock is now 0

        $this->asUser($admin)->deleteJson("/api/admin/products/{$product->id}")
            ->assertUnprocessable()
            ->assertJsonFragment(['message' => 'This product is part of a pending allocation and cannot be deleted yet.']);
    }
}   