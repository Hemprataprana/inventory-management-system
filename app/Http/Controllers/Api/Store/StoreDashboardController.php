<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\StoreStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreDashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $store = $request->user()->store;
        abort_if(! $store, 403, 'No store is assigned to your account.');
        $items = StoreStock::where('store_id', $store->id)->where('quantity', '>', 0)->count();
        $lowStock = StoreStock::where('store_id', $store->id)
            ->whereHas('product', fn ($q) => $q->whereColumn('store_stock.quantity', '<=', 'products.reorder_level'))
            ->count();
        $incoming = Allocation::where('store_id', $store->id)->where('status', 'pending')->count();
        return response()->json([
            'store'     => $store->only(['id', 'name', 'code', 'address', 'phone']),
            'items'     => $items,
            'low_stock' => $lowStock,
            'incoming'  => $incoming,
        ]);
    }
}