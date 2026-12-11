<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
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

    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);

        $requests = StockRequest::with(['store:id,name,code', 'requester:id,name'])
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity')
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->when($request->store_id, fn ($q, $id) => $q->where('store_id', $id))
            ->when($request->urgency, fn ($q, $urgency) => $q->where('urgency', $urgency))
            ->when($request->q, fn ($q, $term) => $q->where('reference_no', 'like', "%{$term}%"))
            ->when($request->from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate($perPage);

        return response()->json($requests);
    }

    public function show(StockRequest $stockRequest): JsonResponse
    {
        $stockRequest->load([
            'store:id,name,code',
            'requester:id,name',
            'reviewer:id,name',
            'allocation:id,reference_no,status',
            'items.product.warehouseStock:id,product_id,quantity',
        ]);

        // what the store already holds, to help the admin decide
        $storeQty = StoreStock::where('store_id', $stockRequest->store_id)
            ->whereIn('product_id', $stockRequest->items->pluck('product_id'))
            ->pluck('quantity', 'product_id');

        $stockRequest->items->each(
            fn ($item) => $item->setAttribute('store_quantity', (int) ($storeQty[$item->product_id] ?? 0))
        );

        return response()->json(['data' => $stockRequest]);
    }

    public function approve(Request $request, StockRequest $stockRequest): JsonResponse
    {
        $data = $request->validate([
            'admin_note'                 => ['nullable', 'string', 'max:255'],
            'items'                      => ['required', 'array', 'min:1'],
            'items.*.product_id'         => ['required', 'integer', 'distinct'],
            'items.*.approved_quantity'  => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $approved = $this->service->approve($stockRequest->id, $data['items'], $data['admin_note'] ?? null, $request->user());

        return response()->json([
            'message' => "Request {$approved->reference_no} approved. Allocation {$approved->allocation->reference_no} created and sent to the store.",
            'data'    => $approved,
        ]);
    }

    public function reject(Request $request, StockRequest $stockRequest): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $rejected = $this->service->reject($stockRequest->id, $data['reason'], $request->user());

        return response()->json(['message' => "Request {$rejected->reference_no} rejected.", 'data' => $rejected]);
    }
}