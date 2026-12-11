<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MovementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $perPage = min(max((int) $request->input('per_page', 15), 5), 50);

        $movements = StockMovement::where('store_id', $request->user()->store_id)   // own store only
            ->with(['product:id,name,sku,unit', 'creator:id,name'])
            ->when($request->q, function ($query, $term) {
                $query->whereHas('product', function ($p) use ($term) {
                    $p->where(function ($w) use ($term) {
                        $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                    });
                });
            })
            ->when($request->type, fn ($q, $type) => $q->where('type', $type))
            ->when($request->direction, fn ($q, $dir) => $q->where('direction', $dir))
            ->when($request->from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate($perPage);

        return response()->json($movements);
    }
}