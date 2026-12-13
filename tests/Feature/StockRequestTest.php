<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;

class StockRequestTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    private function raise(User $storeUser, Product $product, int $qty)
    {
        return $this->asUser($storeUser)->postJson('/api/store/stock-requests', [
            'urgency' => 'high',
            'note'    => 'Running low',
            'items'   => [['product_id' => $product->id, 'quantity' => $qty]],
        ]);
    }

    private function approve(User $admin, int $requestId, Product $product, int $approved)
    {
        return $this->asUser($admin)->postJson("/api/admin/stock-requests/{$requestId}/approve", [
            'admin_note' => 'OK',
            'items'      => [['product_id' => $product->id, 'approved_quantity' => $approved]],
        ]);
    }

    public function test_a_store_can_raise_a_request(): void
    {
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $response = $this->raise($storeUser, $product, 20)->assertCreated();

        $this->assertDatabaseHas('stock_requests', [
            'id' => $response->json('data.id'), 'store_id' => $storeUser->store_id, 'status' => 'pending', 'urgency' => 'high',
        ]);
        $this->assertDatabaseHas('stock_request_items', ['product_id' => $product->id, 'quantity' => 20, 'approved_quantity' => 0]);
    }

    public function test_a_partial_approval_creates_an_allocation_for_the_approved_quantity_only(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 20)->json('data.id');

        $this->approve($admin, $id, $product, 6)->assertOk();

        $request = StockRequest::find($id);
        $this->assertSame('partially_approved', $request->status);
        $this->assertNotNull($request->allocation_id);
        $this->assertDatabaseHas('allocation_items', ['allocation_id' => $request->allocation_id, 'product_id' => $product->id, 'quantity' => 6]);
        $this->assertDatabaseHas('stock_request_items', ['stock_request_id' => $id, 'approved_quantity' => 6]);
        $this->assertSame(44, $this->warehouseQty($product));
    }

    public function test_a_full_approval_is_marked_approved(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 20)->json('data.id');
        $this->approve($admin, $id, $product, 20)->assertOk();

        $this->assertSame('approved', StockRequest::find($id)->status);
    }

    public function test_the_request_becomes_fulfilled_when_the_store_confirms_receipt(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 20)->json('data.id');
        $this->approve($admin, $id, $product, 20)->assertOk();

        $allocationId = StockRequest::find($id)->allocation_id;
        $this->asUser($storeUser)->postJson("/api/store/allocations/{$allocationId}/receive")->assertOk();

        $this->assertSame('fulfilled', StockRequest::find($id)->status);
        $this->assertSame(20, $this->storeQty($storeUser->store, $product));
    }

    public function test_cancelling_the_allocation_reopens_the_request(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 20)->json('data.id');
        $this->approve($admin, $id, $product, 20)->assertOk();
        $allocationId = StockRequest::find($id)->allocation_id;

        $this->asUser($admin)->postJson("/api/admin/allocations/{$allocationId}/cancel", ['reason' => 'Wrong store'])->assertOk();

        $request = StockRequest::find($id);
        $this->assertSame('pending', $request->status);
        $this->assertNull($request->allocation_id);
        $this->assertStringContainsString('cancelled', $request->admin_note);
        $this->assertSame(50, $this->warehouseQty($product));
    }

    public function test_approval_fails_cleanly_when_the_warehouse_is_short(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(5);

        $id = $this->raise($storeUser, $product, 10)->json('data.id');

        $this->approve($admin, $id, $product, 10)->assertUnprocessable();

        $this->assertSame('pending', StockRequest::find($id)->status);
        $this->assertSame(5, $this->warehouseQty($product));
        $this->assertDatabaseCount('allocations', 0);
    }

    public function test_the_approved_quantity_cannot_exceed_the_requested_quantity(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 10)->json('data.id');

        $this->approve($admin, $id, $product, 11)->assertUnprocessable();
        $this->assertSame('pending', StockRequest::find($id)->status);
    }

    public function test_a_request_cannot_be_approved_twice(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 10)->json('data.id');

        $this->approve($admin, $id, $product, 10)->assertOk();
        $this->approve($admin, $id, $product, 10)->assertUnprocessable();

        $this->assertSame(40, $this->warehouseQty($product));   // allocated once, not twice
    }

    public function test_rejecting_needs_a_reason_and_leaves_stock_alone(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 10)->json('data.id');

        $this->asUser($admin)->postJson("/api/admin/stock-requests/{$id}/reject", [])->assertUnprocessable();
        $this->asUser($admin)->postJson("/api/admin/stock-requests/{$id}/reject", ['reason' => 'Out of budget'])->assertOk();

        $this->assertDatabaseHas('stock_requests', ['id' => $id, 'status' => 'rejected', 'admin_note' => 'Out of budget']);
        $this->assertSame(50, $this->warehouseQty($product));
    }

    public function test_a_store_can_cancel_its_own_pending_request_only(): void
    {
        $storeUser = $this->makeStoreUser();
        $other = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 10)->json('data.id');

        $this->asUser($other)->postJson("/api/store/stock-requests/{$id}/cancel")->assertNotFound();
        $this->asUser($storeUser)->postJson("/api/store/stock-requests/{$id}/cancel")->assertOk();

        $this->assertSame('cancelled', StockRequest::find($id)->status);
    }

    public function test_store_users_cannot_approve_requests(): void
    {
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->raise($storeUser, $product, 10)->json('data.id');

        $this->asUser($storeUser)->postJson("/api/admin/stock-requests/{$id}/approve", [
            'items' => [['product_id' => $product->id, 'approved_quantity' => 10]],
        ])->assertForbidden();
    }
}