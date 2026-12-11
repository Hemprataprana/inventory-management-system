<?php

namespace App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class StoreController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $stores = Store::withCount(['users', 'stock'])
            ->when($request->boolean('active'), fn($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();
        return response()->json(['data' => $stores]);
    }

    public function store(Request $request): JsonResponse
    {
        $store = Store::create($this->validated($request));
        return response()->json(['message' => 'Store created.', 'data' => $store], 201);
    }

    public function update(Request $request, Store $store): JsonResponse
    {
        $store->update($this->validated($request, $store));
        return response()->json(['message' => 'Store updated.', 'data' => $store]);
    }

    public function destroy(Store $store): JsonResponse
    {
        if ($store->users()->exists() || $store->stock()->exists() || $store->allocations()->exists()) {
            return response()->json([
                'message' => 'This store has users, stock or allocation history. Deactivate it instead of deleting.',
            ], 422);
        }
        $store->delete();
        return response()->json(['message' => 'Store deleted.']);
    }
    private function validated(Request $request, ?Store $store = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('stores', 'code')->ignore($store?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}