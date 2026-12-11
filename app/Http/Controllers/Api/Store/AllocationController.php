<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Services\AllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AllocationController extends Controller
{
    public function __construct(private AllocationService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);
        $allocations = Allocation::where('store_id', $request->user()->store_id)
            ->with('allocator:id,name')
            ->withCount('items')
            ->withSum('items as total_quantity', 'quantity')
            ->when($request->status, fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate($perPage);
        return response()->json($allocations);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $allocation = $this->own($request, $id)
            ->load(['allocator:id,name', 'closer:id,name', 'items.product:id,name,sku,unit']);
        return response()->json(['data' => $allocation]);
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        $allocation = $this->own($request, $id);
        $this->service->receive($allocation->id, $request->user());
        return response()->json(['message' => "Allocation {$allocation->reference_no} received. Stock added to your store."]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $allocation = $this->own($request, $id);
        $this->service->reject($allocation->id, $data['reason'], $request->user());
        return response()->json(['message' => "Allocation {$allocation->reference_no} rejected. Stock returned to the warehouse."]);
    }

    /** Only allocations of the logged-in user's own store: other ids give 404 */
    private function own(Request $request, int $id): Allocation
    {
        return Allocation::where('store_id', $request->user()->store_id)->findOrFail($id);
    }
}