<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\Store;
use App\Models\StoreStock;
use App\Models\User;
use App\Models\WarehouseStock;
use App\Services\AllocationService;
use App\Services\StockRequestService;
use App\Services\StockService;
use App\Services\StoreOperationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DemoDataSeeder extends Seeder
{
    public function run(
        StockService $stock,
        AllocationService $allocations,
        StockRequestService $requests,
        StoreOperationService $ops
    ): void {
        if (app()->isProduction()) {
            $this->command->error('The demo seeder is not allowed in production.');
            return;
        }

        if (User::where('email', 'admin@demo.test')->exists()) {
            $this->command->warn('Demo data already exists. Run "php artisan migrate:fresh" to start over.');
            return;
        }

        $base = Carbon::now();
        $at = fn (int $daysAgo, int $hour = 10) => Carbon::setTestNow($base->copy()->subDays($daysAgo)->setTime($hour, 0));

        /* ---- people and places ---- */
        $admin = User::create([
            'name' => 'Demo Admin', 'email' => 'admin@demo.test', 'password' => 'Admin@12345',
            'role' => 'admin', 'status' => 'approved', 'approved_at' => now(),
        ]);

        $stores = [];
        foreach ([
            ['Noida', 'ST-NOI', 'Sector 18, Noida'],
            ['Ghaziabad', 'ST-GZB', 'Raj Nagar, Ghaziabad'],
            ['Delhi', 'ST-DEL', 'Lajpat Nagar, Delhi'],
        ] as [$city, $code, $address]) {
            $store = Store::create(['name' => $city . ' Store', 'code' => $code, 'address' => $address, 'is_active' => true]);
            $user = User::create([
                'name' => $city . ' Manager', 'email' => strtolower($city) . '@demo.test', 'password' => 'Store@12345',
                'role' => 'store', 'status' => 'approved', 'store_id' => $store->id,
                'approved_by' => $admin->id, 'approved_at' => now(),
            ]);
            $stores[] = [$store, $user];
        }

        /* ---- catalogue: name, sku, unit, price, reorder level ---- */
        $catalog = [
            'Groceries'   => [['Basmati Rice 5kg', 'GRC-001', 'bag', 620, 40], ['Sugar 1kg', 'GRC-002', 'pkt', 48, 60], ['Toor Dal 1kg', 'GRC-003', 'pkt', 145, 40]],
            'Stationery'  => [['A4 Paper Ream', 'STN-001', 'ream', 290, 30], ['Ball Pen Box', 'STN-002', 'box', 120, 25], ['Spiral Notebook', 'STN-003', 'pcs', 60, 50]],
            'Electronics' => [['LED Bulb 9W', 'ELC-001', 'pcs', 95, 40], ['Extension Board', 'ELC-002', 'pcs', 380, 15], ['AA Batteries 4pk', 'ELC-003', 'pkt', 110, 30]],
            'Household'   => [['Dish Wash Liquid', 'HHD-001', 'btl', 135, 30], ['Floor Cleaner 1L', 'HHD-002', 'btl', 180, 25]],
        ];

        $products = [];
        foreach ($catalog as $categoryName => $rows) {
            $category = Category::create(['name' => $categoryName]);
            foreach ($rows as [$name, $sku, $unit, $price, $reorder]) {
                $products[$sku] = Product::create([
                    'category_id' => $category->id, 'name' => $name, 'sku' => $sku, 'unit' => $unit,
                    'price' => $price, 'reorder_level' => $reorder, 'is_active' => true,
                ]);
            }
        }
        $list = array_values($products);

        /* ---- 28 days ago: the warehouse buys stock ---- */
        $at(28, 9);
        foreach ($list as $p) {
            $stock->addToWarehouse($p->id, $p->reorder_level * 9, 'purchase', $admin->id, [
                'supplier' => 'Demo Wholesale Co.', 'batch_no' => 'B-' . $p->sku,
            ]);
        }

        /* ---- 26 days ago: first allocation to every store, confirmed the same day ---- */
        foreach ($stores as $i => [$store, $user]) {
            $at(26, 10 + $i);
            $items = array_map(fn ($p) => ['product_id' => $p->id, 'quantity' => (int) round($p->reorder_level * (2 - $i * 0.3))], $list);
            $allocation = $allocations->create($store->id, $items, 'Opening stock', $admin);
            $at(26, 14 + $i);
            $allocations->receive($allocation->id, $user);
        }

        /* ---- 24 days ago until yesterday: sales, and an occasional damage report ---- */
        for ($ago = 24; $ago >= 1; $ago--) {
            $at($ago, 11);
            foreach ($stores as $s => [$store, $user]) {
                for ($k = 0; $k < 3; $k++) {
                    $p = $list[($ago + $s + $k * 3) % count($list)];
                    $have = (int) (StoreStock::where('store_id', $store->id)->where('product_id', $p->id)->value('quantity') ?? 0);
                    $qty = min(1 + (($ago + $k) % 4), $have);
                    if ($qty > 0) {
                        $ops->stockOut($user, $p->id, $qty, 'sold', 'Counter sale');
                    }
                }

                if ($ago % 9 === 0) {
                    $p = $list[($ago + $s) % count($list)];
                    $have = (int) (StoreStock::where('store_id', $store->id)->where('product_id', $p->id)->value('quantity') ?? 0);
                    if ($have > 1) {
                        $ops->reportDamage($user, $p->id, 1, $ago % 2 ? 'damaged' : 'expired', 'Found during shelf check');
                    }
                }
            }
        }

        /* ---- 12 days ago: second allocation to every store ---- */
        foreach ($stores as $i => [$store, $user]) {
            $at(12, 10 + $i);
            $items = array_map(fn ($p) => ['product_id' => $p->id, 'quantity' => $p->reorder_level], $list);
            $allocation = $allocations->create($store->id, $items, 'Weekly refill', $admin);
            $at(12, 15 + $i);
            $allocations->receive($allocation->id, $user);
        }

        /* ---- a request that is approved partially and fulfilled ---- */
        [$noida, $noidaUser] = $stores[0];
        $at(9, 10);
        $request = $requests->create($noidaUser, [
            ['product_id' => $products['GRC-001']->id, 'quantity' => 40],
            ['product_id' => $products['GRC-002']->id, 'quantity' => 30],
        ], 'high', 'Festival week, expecting a rush');

        $at(8, 11);
        $requests->approve($request->id, [
            ['product_id' => $products['GRC-001']->id, 'approved_quantity' => 25],
            ['product_id' => $products['GRC-002']->id, 'approved_quantity' => 30],
        ], 'Rice is limited, sending 25', $admin);

        $at(7, 10);
        $allocations->receive(StockRequest::find($request->id)->allocation_id, $noidaUser);

        /* ---- open items for the dashboards: a pending allocation and a pending request ---- */
        [$delhi] = $stores[2];
        $at(1, 16);
        $allocations->create($delhi->id, [
            ['product_id' => $products['STN-001']->id, 'quantity' => 15],
            ['product_id' => $products['ELC-001']->id, 'quantity' => 20],
        ], 'Waiting for the store to confirm', $admin);

        [, $ghaziabadUser] = $stores[1];
        $at(0, 9);
        $requests->create($ghaziabadUser, [
            ['product_id' => $products['HHD-001']->id, 'quantity' => 25],
        ], 'normal', 'Running low');

        /* ---- warehouse alerts: one low item and one sold-out item ---- */
        foreach (['ELC-002' => 3, 'HHD-002' => 0] as $sku => $leave) {
            $have = (int) WarehouseStock::where('product_id', $products[$sku]->id)->value('quantity');
            if ($have > $leave) {
                $stock->removeFromWarehouse($products[$sku]->id, $have - $leave, 'adjust', $admin->id, ['note' => 'Stock count correction']);
            }
        }

        Carbon::setTestNow();   // back to the real clock

        $this->command->info('Demo data created.');
        $this->command->line('Admin:  admin@demo.test   / Admin@12345');
        $this->command->line('Stores: noida@demo.test, ghaziabad@demo.test, delhi@demo.test / Store@12345');
    }
}