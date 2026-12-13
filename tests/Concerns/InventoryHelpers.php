<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\User;
use App\Models\WarehouseStock;
use App\Services\StockService;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;

trait InventoryHelpers
{
    protected function makeAdmin(): User
    {
        return User::create([
            'name'        => 'Test Admin',
            'email'       => 'admin-' . Str::lower(Str::random(6)) . '@example.com',
            'password'    => 'Admin@12345',
            'role'        => 'admin',
            'status'      => 'approved',
            'approved_at' => now(),
        ]);
    }

    protected function makeStore(array $overrides = []): Store
    {
        return Store::create(array_merge([
            'name'      => 'Store ' . Str::random(5),
            'code'      => 'ST-' . Str::upper(Str::random(6)),
            'is_active' => true,
        ], $overrides));
    }

    /** An approved store user (password: Store@12345) who belongs to a store */
    protected function makeStoreUser(?Store $store = null, string $status = 'approved'): User
    {
        $store ??= $this->makeStore();

        return User::create([
            'name'     => 'Store User',
            'email'    => 'store-' . Str::lower(Str::random(6)) . '@example.com',
            'password' => 'Store@12345',
            'role'     => 'store',
            'status'   => $status,
            'store_id' => $store->id,
        ]);
    }

    protected function makeProduct(int $warehouseQty = 0, array $overrides = []): Product
    {
        $category = Category::firstOrCreate(['name' => 'General']);

        $product = Product::create(array_merge([
            'category_id'   => $category->id,
            'name'          => 'Product ' . Str::random(5),
            'sku'           => 'SKU-' . Str::upper(Str::random(8)),
            'unit'          => 'pcs',
            'price'         => 10,
            'reorder_level' => 5,
            'is_active'     => true,
        ], $overrides));

        if ($warehouseQty > 0) {
            app(StockService::class)->addToWarehouse($product->id, $warehouseQty, 'purchase', null);
        }

        return $product;
    }

    protected function giveStoreStock(Store $store, Product $product, int $qty): void
    {
        app(StockService::class)->addToStore($store->id, $product->id, $qty, 'receive', null);
    }

    protected function warehouseQty(Product $product): int
    {
        return (int) WarehouseStock::where('product_id', $product->id)->value('quantity');
    }

    protected function storeQty(Store $store, Product $product): int
    {
        return (int) StoreStock::where('store_id', $store->id)->where('product_id', $product->id)->value('quantity');
    }

    /** Send the next requests with this user's token (no login call, so the login rate limit is not used up) */
    protected function asUser(User $user): static
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    protected function asGuest(): static
    {
        return $this->flushHeaders();
    }
}