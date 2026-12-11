<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\StoreStock;
use App\Services\StockRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockRequestController extends Controller
{
    public function __construct(private StockRequestService $service)
    {
    }

    /** Active products the store can ask for, with what the store holds right now */
    public function products(Request $request): JsonResponse
    {
        $products = Product::where('is_active', true)
            ->when($request->q, function ($query, $term) {
                $query->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                });
            })
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'sku', 'unit', 'image']);

        $mine = StoreStock::where('store_id', $request->user()->store_id)
            ->whereIn('product_id', $products->pluck('id'))
            ->pluck('quantity', 'product_id');

        $products->each(fn ($p) => $p->setAttribute('in_store', (int) ($mine[$p->id] ?? 0)));

        return response()->json(['data' => $products]);
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);

        $requests = StockRequest::where('store_id', $request->user()->store_id)
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity')
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate($perPage);

        return response()->json($requests);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $stockRequest = $this->own($request, $id)->load([
            'items.product:id,name,sku,unit',
            'requester:id,name',
            'reviewer:id,name',
            'allocation:id,reference_no,status',
        ]);

        return response()->json(['data' => $stockRequest]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'urgency'            => ['required', Rule::in(['low', 'normal', 'high'])],
            'note'               => ['nullable', 'string', 'max:500'],
            'items'              => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('products', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'items.*.quantity'   => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);

        $stockRequest = $this->service->create($request->user(), $data['items'], $data['urgency'], $data['note'] ?? null);

        return response()->json([
            'message' => "Request {$stockRequest->reference_no} sent to the admin.",
            'data'    => $stockRequest,
        ], 201);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $stockRequest = $this->own($request, $id);

        $this->service->cancel($stockRequest->id);

        return response()->json(['message' => "Request {$stockRequest->reference_no} cancelled."]);
    }

    /** Only requests of the logged-in user's own store: other ids give 404 */
    private function own(Request $request, int $id): StockRequest
    {
        return StockRequest::where('store_id', $request->user()->store_id)->findOrFail($id);
    }
}