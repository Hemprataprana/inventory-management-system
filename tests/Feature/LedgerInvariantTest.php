<?php

namespace Tests\Feature;

use App\Models\StockMovement;
use App\Models\StoreStock;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;

class LedgerInvariantTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    /**
     * Whatever happens, for every product:
     *   warehouse + stores + (sold or written off) == purchased net of adjustments
     */
    public function test_no_stock_is_ever_created_or_lost(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $store = $storeUser->store;
        $product = $this->makeProduct();

        app(StockService::class)->addToWarehouse($product->id, 100, 'purchase', $admin->id);

        $this->asUser($admin)->postJson('/api/admin/warehouse/adjust', [
            'product_id' => $product->id, 'direction' => 'out', 'quantity' => 2, 'reason' => 'Count correction',
        ])->assertCreated();

        $allocate = fn (int $qty) => $this->asUser($admin)->postJson('/api/admin/allocations', [
            'store_id' => $store->id, 'items' => [['product_id' => $product->id, 'quantity' => $qty]],
        ])->assertCreated()->json('data.id');

        // 30 allocated and received
        $first = $allocate(30);
        $this->asUser($storeUser)->postJson("/api/store/allocations/{$first}/receive")->assertOk();

        // 20 allocated, then cancelled by the admin
        $second = $allocate(20);
        $this->asUser($admin)->postJson("/api/admin/allocations/{$second}/cancel", ['reason' => 'Mistake'])->assertOk();

        // 10 allocated, then rejected by the store
        $third = $allocate(10);
        $this->asUser($storeUser)->postJson("/api/store/allocations/{$third}/reject", ['reason' => 'Not needed'])->assertOk();

        // the store sells 5 and writes off 3
        $this->asUser($storeUser)->postJson('/api/store/stock-out', [
            'product_id' => $product->id, 'quantity' => 5, 'reason' => 'sold',
        ])->assertCreated();
        $this->asUser($storeUser)->postJson('/api/store/damage-reports', [
            'product_id' => $product->id, 'quantity' => 3, 'type' => 'damaged',
        ])->assertCreated();

        $warehouse = $this->warehouseQty($product);
        $inStores = (int) StoreStock::where('product_id', $product->id)->sum('quantity');
        $leftStores = (int) StockMovement::where('product_id', $product->id)->whereNotNull('store_id')->where('direction', 'out')->sum('quantity');
        $purchasedNet = (int) StockMovement::where('product_id', $product->id)
            ->whereIn('type', ['purchase', 'adjust'])->get()
            ->sum(fn ($m) => $m->direction === 'in' ? $m->quantity : -$m->quantity);

        $this->assertSame(68, $warehouse);          // 100 - 2 - 30
        $this->assertSame(22, $inStores);           // 30 - 5 - 3
        $this->assertSame(8, $leftStores);          // 5 sold + 3 written off
        $this->assertSame(98, $purchasedNet);       // 100 - 2
        $this->assertSame($purchasedNet, $warehouse + $inStores + $leftStores);
    }

    public function test_the_running_balance_in_the_ledger_always_matches_the_real_stock(): void
    {
        $admin = $this->makeAdmin();
        $storeUser = $this->makeStoreUser();
        $product = $this->makeProduct(50);

        $id = $this->asUser($admin)->postJson('/api/admin/allocations', [
            'store_id' => $storeUser->store_id, 'items' => [['product_id' => $product->id, 'quantity' => 12]],
        ])->json('data.id');
        $this->asUser($storeUser)->postJson("/api/store/allocations/{$id}/receive")->assertOk();
        $this->asUser($storeUser)->postJson('/api/store/stock-out', ['product_id' => $product->id, 'quantity' => 4, 'reason' => 'used'])->assertCreated();

        $lastWarehouse = StockMovement::where('product_id', $product->id)->whereNull('store_id')->latest('id')->value('balance_after');
        $lastStore = StockMovement::where('product_id', $product->id)->where('store_id', $storeUser->store_id)->latest('id')->value('balance_after');

        $this->assertSame($this->warehouseQty($product), $lastWarehouse);
        $this->assertSame($this->storeQty($storeUser->store, $product), $lastStore);
    }
}