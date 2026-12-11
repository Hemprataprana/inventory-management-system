<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\Product;
use App\Services\AllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AllocationController extends Controller
{
    public function __construct(private AllocationService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);
        $allocations = Allocation::with(['store:id,name,code', 'allocator:id,name'])
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity')
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->store_id, fn ($q, $id) => $q->where('store_id', $id))
            ->when($request->q, fn ($q, $term) => $q->where('reference_no', 'like', "%{$term}%"))
            ->when($request->from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate($perPage);
        return response()->json($allocations);
    }

    public function show(Allocation $allocation): JsonResponse
    {
        $allocation->load(['store:id,name,code', 'allocator:id,name', 'closer:id,name', 'items.product:id,name,sku,unit']);
        return response()->json(['data' => $allocation]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'store_id'             => ['required', 'integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'note'                 => ['nullable', 'string', 'max:500'],
            'items'                => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id'   => [
                'required', 'integer', 'distinct',
                Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'items.*.quantity'     => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);
        $allocation = $this->service->create($data['store_id'], $data['items'], $data['note'] ?? null, $request->user());
        return response()->json([
            'message' => "Allocation {$allocation->reference_no} created and sent to {$allocation->store->name}.",
            'data'    => $allocation,
        ], 201);
    }

    public function cancel(Request $request, Allocation $allocation): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $allocation = $this->service->cancel($allocation->id, $data['reason'], $request->user());
        return response()->json([
            'message' => "Allocation {$allocation->reference_no} cancelled. Stock returned to the warehouse.",
            'data'    => $allocation,
        ]);
    }

    /** Active products that still have warehouse stock, for the product picker */
    public function products(Request $request): JsonResponse
    {
        $products = Product::where('is_active', true)
            ->whereHas('warehouseStock', fn ($q) => $q->where('quantity', '>', 0))
            ->with('warehouseStock:id,product_id,quantity')
            ->when($request->q, function ($query, $term) {
                $query->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                });
            })
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'sku', 'unit', 'image']);
        return response()->json(['data' => $products]);
    }
}