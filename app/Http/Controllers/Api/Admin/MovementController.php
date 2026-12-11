<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MovementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date'],
        ]);

        $perPage = min(max((int) $request->input('per_page', 15), 5), 50);

        $movements = StockMovement::with([
                'product:id,name,sku,unit,deleted_at',
                'store:id,name,code',
                'creator:id,name',
            ])
            ->when($request->product_id, fn ($q, $id) => $q->where('product_id', $id))
            ->when($request->q, function ($query, $term) {
                $query->whereHas('product', function ($p) use ($term) {
                    $p->where(function ($w) use ($term) {
                        $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                    });
                });
            })
            ->when($request->type, fn ($q, $type) => $q->where('type', $type))
            ->when($request->direction, fn ($q, $dir) => $q->where('direction', $dir))
            ->when($request->location === 'warehouse', fn ($q) => $q->whereNull('store_id'))
            ->when($request->store_id, fn ($q, $id) => $q->where('store_id', $id))
            ->when($request->from, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($request->to, fn ($q, $date) => $q->whereDate('created_at', '<=', $date))
            ->latest('id')
            ->paginate($perPage);

        return response()->json($movements);
    }
}