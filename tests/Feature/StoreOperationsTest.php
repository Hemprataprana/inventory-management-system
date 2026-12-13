<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;

class StoreOperationsTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    public function test_stock_out_reduces_the_store_stock_and_is_recorded(): void
    {
        $user = $this->makeStoreUser();
        $product = $this->makeProduct();
        $this->giveStoreStock($user->store, $product, 20);

        $this->asUser($user)->postJson('/api/store/stock-out', [
            'product_id' => $product->id, 'quantity' => 5, 'reason' => 'sold', 'note' => 'Counter sale',
        ])->assertCreated();

        $this->assertSame(15, $this->storeQty($user->store, $product));
        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $user->store_id, 'product_id' => $product->id, 'type' => 'sale', 'direction' => 'out', 'quantity' => 5, 'balance_after' => 15,
        ]);
    }

    public function test_stock_out_cannot_exceed_what_the_store_has(): void
    {
        $user = $this->makeStoreUser();
        $product = $this->makeProduct();
        $this->giveStoreStock($user->store, $product, 3);

        $this->asUser($user)->postJson('/api/store/stock-out', [
            'product_id' => $product->id, 'quantity' => 4, 'reason' => 'sold',
        ])->assertUnprocessable();

        $this->assertSame(3, $this->storeQty($user->store, $product));
    }

    public function test_stock_out_needs_a_product_the_store_actually_holds(): void
    {
        $user = $this->makeStoreUser();
        $product = $this->makeProduct(10);

        $this->asUser($user)->postJson('/api/store/stock-out', [
            'product_id' => $product->id, 'quantity' => 1, 'reason' => 'sold',
        ])->assertUnprocessable()->assertJsonValidationErrors(['product_id']);
    }

    public function test_a_store_cannot_sell_another_stores_stock(): void
    {
        $owner = $this->makeStoreUser();
        $other = $this->makeStoreUser();
        $product = $this->makeProduct();
        $this->giveStoreStock($owner->store, $product, 10);

        $this->asUser($other)->postJson('/api/store/stock-out', [
            'product_id' => $product->id, 'quantity' => 1, 'reason' => 'sold',
        ])->assertUnprocessable();

        $this->assertSame(10, $this->storeQty($owner->store, $product));
    }

    public function test_a_damage_report_writes_off_stock_and_saves_the_report(): void
    {
        $user = $this->makeStoreUser();
        $product = $this->makeProduct();
        $this->giveStoreStock($user->store, $product, 10);

        $this->asUser($user)->postJson('/api/store/damage-reports', [
            'product_id' => $product->id, 'quantity' => 2, 'type' => 'expired', 'note' => 'Past date',
        ])->assertCreated();

        $this->assertSame(8, $this->storeQty($user->store, $product));
        $this->assertDatabaseHas('damage_reports', ['store_id' => $user->store_id, 'product_id' => $product->id, 'quantity' => 2, 'type' => 'expired']);
        $this->assertDatabaseHas('stock_movements', ['store_id' => $user->store_id, 'type' => 'damage', 'direction' => 'out', 'quantity' => 2]);
    }

    public function test_a_failed_damage_report_leaves_nothing_behind(): void
    {
        $user = $this->makeStoreUser();
        $product = $this->makeProduct();
        $this->giveStoreStock($user->store, $product, 1);

        $this->asUser($user)->postJson('/api/store/damage-reports', [
            'product_id' => $product->id, 'quantity' => 2, 'type' => 'damaged',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('damage_reports', 0);
        $this->assertSame(1, $this->storeQty($user->store, $product));
    }

    public function test_a_store_only_sees_its_own_history(): void
    {
        $a = $this->makeStoreUser();
        $b = $this->makeStoreUser();
        $product = $this->makeProduct();
        $this->giveStoreStock($a->store, $product, 5);
        $this->giveStoreStock($b->store, $product, 7);

        $response = $this->asUser($a)->getJson('/api/store/movements')->assertOk();

        $storeIds = collect($response->json('data'))->pluck('store_id')->unique()->values()->all();

        $this->assertSame([$a->store_id], $storeIds);
    }

    public function test_admin_damage_reports_list_is_admin_only(): void
    {
        $this->asUser($this->makeStoreUser())->getJson('/api/admin/damage-reports')->assertForbidden();
        $this->asUser($this->makeAdmin())->getJson('/api/admin/damage-reports')->assertOk();
    }
}