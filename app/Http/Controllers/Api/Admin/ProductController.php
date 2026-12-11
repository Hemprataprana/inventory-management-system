<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WarehouseStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\AllocationItem;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);
        $products = Product::with(['category:id,name', 'warehouseStock:id,product_id,quantity'])
            ->when($request->q, function ($query, $term) {
                $query->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhere('sku', 'like', "%{$term}%");
                });
            })
            ->when($request->category_id, fn($q, $id) => $q->where('category_id', $id))
            ->when($request->status === 'active', fn($q) => $q->where('is_active', true))
            ->when($request->status === 'inactive', fn($q) => $q->where('is_active', false))
            ->when($request->stock === 'low', function ($q) {
                $q->whereHas('warehouseStock', fn($w) => $w->whereColumn('warehouse_stock.quantity', '<=', 'products.reorder_level'));
            })
            ->latest('id')
            ->paginate($perPage);
        return response()->json($products);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        unset($data['image'], $data['remove_image']);
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('products', 'public');
        }
        $product = DB::transaction(function () use ($data) {
            $product = Product::create($data);
            WarehouseStock::create(['product_id' => $product->id, 'quantity' => 0]);
            return $product;
        });
        return response()->json([
            'message' => 'Product created.',
            'data' => $product->load('category:id,name'),
        ], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $this->validated($request, $product);
        unset($data['image'], $data['remove_image']);
        if ($request->hasFile('image')) {
            $this->deleteImage($product->image);
            $data['image'] = $request->file('image')->store('products', 'public');
        } elseif ($request->boolean('remove_image')) {
            $this->deleteImage($product->image);
            $data['image'] = null;
        }
        $product->update($data);
        return response()->json([
            'message' => 'Product updated.',
            'data' => $product->load('category:id,name'),
        ]);
    }

    public function destroy(Product $product): JsonResponse
    {
        $inPendingAllocation = AllocationItem::where('product_id', $product->id)
            ->whereHas('allocation', fn($q) => $q->where('status', 'pending'))
            ->exists();

        if ($inPendingAllocation) {
            return response()->json([
                'message' => 'This product is part of a pending allocation and cannot be deleted yet.',
            ], 422);
        }
        $warehouseQty = (int) ($product->warehouseStock?->quantity ?? 0);
        $storeQty = (int) $product->storeStock()->sum('quantity');
        if ($warehouseQty > 0 || $storeQty > 0) {
            return response()->json([
                'message' => 'This product still has stock. Deactivate it instead of deleting.',
            ], 422);
        }
        $product->delete();
        return response()->json(['message' => 'Product deleted.']);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product?->id)],
            'unit' => ['required', 'string', 'max:20'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:1000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ]);
    }

    private function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}