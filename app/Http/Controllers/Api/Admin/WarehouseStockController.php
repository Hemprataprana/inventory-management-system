<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WarehouseStockController extends Controller
{
    public function __construct(private StockService $stock)
    {
    }

    public function summary(): JsonResponse
    {
        $row = DB::table('warehouse_stock')
            ->join('products', 'products.id', '=', 'warehouse_stock.product_id')
            ->whereNull('products.deleted_at')
            ->selectRaw('
                COALESCE(SUM(warehouse_stock.quantity), 0) AS units,
                COALESCE(SUM(warehouse_stock.quantity * products.price), 0) AS value,
                COALESCE(SUM(warehouse_stock.quantity = 0), 0) AS out_count,
                COALESCE(SUM(warehouse_stock.quantity > 0 AND warehouse_stock.quantity <= products.reorder_level), 0) AS low_count
            ')
            ->first();

        return response()->json([
            'units' => (int) $row->units,
            'value' => (float) $row->value,
            'out'   => (int) $row->out_count,
            'low'   => (int) $row->low_count,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);

        $products = Product::with(['category:id,name', 'warehouseStock:id,product_id,quantity'])
            ->withSum('storeStock as stores_quantity', 'quantity')
            ->when($request->q, function ($query, $term) {
                $query->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                      ->orWhere('sku', 'like', "%{$term}%");
                });
            })
            ->when($request->category_id, fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->stock === 'out', fn ($q) => $q->whereHas(
                'warehouseStock', fn ($w) => $w->where('quantity', 0)
            ))
            ->when($request->stock === 'low', fn ($q) => $q->whereHas(
                'warehouseStock',
                fn ($w) => $w->where('quantity', '>', 0)->whereColumn('warehouse_stock.quantity', '<=', 'products.reorder_level')
            ))
            ->when($request->stock === 'in', fn ($q) => $q->whereHas(
                'warehouseStock',
                fn ($w) => $w->whereColumn('warehouse_stock.quantity', '>', 'products.reorder_level')
            ))
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json($products);
    }

    public function receive(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'quantity'   => ['required', 'integer', 'min:1', 'max:1000000'],
            'supplier'   => ['nullable', 'string', 'max:255'],
            'batch_no'   => ['nullable', 'string', 'max:50'],
            'note'       => ['nullable', 'string', 'max:500'],
        ]);

        $movement = $this->stock->addToWarehouse(
            $data['product_id'],
            $data['quantity'],
            'purchase',
            $request->user()->id,
            Arr::only($data, ['supplier', 'batch_no', 'note'])
        );

        return response()->json([
            'message' => "Stock added. New warehouse quantity: {$movement->balance_after}.",
            'data'    => $movement,
        ], 201);
    }

    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'direction'  => ['required', Rule::in(['in', 'out'])],
            'quantity'   => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason'     => ['required', 'string', 'max:500'],
        ]);

        $extra = ['note' => $data['reason']];

        $movement = $data['direction'] === 'in'
            ? $this->stock->addToWarehouse($data['product_id'], $data['quantity'], 'adjust', $request->user()->id, $extra)
            : $this->stock->removeFromWarehouse($data['product_id'], $data['quantity'], 'adjust', $request->user()->id, $extra);

        return response()->json([
            'message' => "Stock adjusted. New warehouse quantity: {$movement->balance_after}.",
            'data'    => $movement,
        ], 201);
    }
}