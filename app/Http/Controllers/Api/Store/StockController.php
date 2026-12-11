<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\StoreStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);
        $stock = StoreStock::where('store_id', $request->user()->store_id)
            ->whereHas('product')
            ->with(['product:id,name,sku,unit,price,reorder_level,image,category_id', 'product.category:id,name'])
            ->when($request->q, function ($query, $term) {
                $query->whereHas('product', function ($p) use ($term) {
                    $p->where(function ($w) use ($term) {
                        $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                    });
                });
            })
            ->when($request->level === 'out', fn ($q) => $q->where('quantity', 0))
            ->when($request->level === 'low', fn ($q) => $q->where('quantity', '>', 0)->whereHas(
                'product', fn ($p) => $p->whereColumn('store_stock.quantity', '<=', 'products.reorder_level')
            ))
            ->when($request->level === 'in', fn ($q) => $q->whereHas(
                'product', fn ($p) => $p->whereColumn('store_stock.quantity', '>', 'products.reorder_level')
            ))
            ->latest('updated_at')
            ->paginate($perPage);
        return response()->json($stock);
    }
}