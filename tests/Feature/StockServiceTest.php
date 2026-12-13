<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientStockException;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\InventoryHelpers;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase, InventoryHelpers;

    public function test_receiving_stock_raises_the_balance_and_writes_a_ledger_row(): void
    {
        $product = $this->makeProduct();

        $movement = app(StockService::class)->addToWarehouse($product->id, 40, 'purchase', null, ['supplier' => 'ABC']);

        $this->assertSame(40, $movement->balance_after);
        $this->assertSame(40, $this->warehouseQty($product));
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'purchase', 'direction' => 'in',
            'quantity' => 40, 'balance_after' => 40, 'supplier' => 'ABC', 'store_id' => null,
        ]);
    }

    public function test_the_balance_after_each_movement_follows_the_running_total(): void
    {
        $product = $this->makeProduct(100);
        $service = app(StockService::class);

        $out = $service->removeFromWarehouse($product->id, 30, 'adjust', null);
        $in = $service->addToWarehouse($product->id, 5, 'purchase', null);

        $this->assertSame(70, $out->balance_after);
        $this->assertSame(75, $in->balance_after);
    }

    public function test_warehouse_stock_can_never_go_below_zero(): void
    {
        $product = $this->makeProduct(10);

        try {
            app(StockService::class)->removeFromWarehouse($product->id, 11, 'adjust', null);
            $this->fail('Expected an InsufficientStockException.');
        } catch (InsufficientStockException $e) {
            $this->assertStringContainsString('Available: 10', $e->getMessage());
        }

        $this->assertSame(10, $this->warehouseQty($product));
        $this->assertDatabaseCount('stock_movements', 1);   // only the original purchase
    }

    public function test_store_stock_can_never_go_below_zero(): void
    {
        $store = $this->makeStore();
        $product = $this->makeProduct();
        $this->giveStoreStock($store, $product, 4);

        $this->expectException(InsufficientStockException::class);

        try {
            app(StockService::class)->removeFromStore($store->id, $product->id, 5, 'sale', null);
        } finally {
            $this->assertSame(4, $this->storeQty($store, $product));
        }
    }

    public function test_a_quantity_below_one_is_rejected(): void
    {
        $product = $this->makeProduct(10);

        $this->expectException(InvalidArgumentException::class);

        app(StockService::class)->removeFromWarehouse($product->id, 0, 'adjust', null);
    }

    public function test_warehouse_receive_and_adjust_endpoints_use_the_same_rules(): void
    {
        $admin = $this->makeAdmin();
        $product = $this->makeProduct(10);

        $this->asUser($admin)->postJson('/api/admin/warehouse/adjust', [
            'product_id' => $product->id, 'direction' => 'out', 'quantity' => 11, 'reason' => 'Count',
        ])->assertUnprocessable();

        $this->asUser($admin)->postJson('/api/admin/warehouse/adjust', [
            'product_id' => $product->id, 'direction' => 'out', 'quantity' => 4, 'reason' => 'Count',
        ])->assertCreated();

        $this->assertSame(6, $this->warehouseQty($product));
    }

    public function test_an_adjustment_needs_a_reason(): void
    {
        $this->asUser($this->makeAdmin())->postJson('/api/admin/warehouse/adjust', [
            'product_id' => $this->makeProduct(10)->id, 'direction' => 'in', 'quantity' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }
}