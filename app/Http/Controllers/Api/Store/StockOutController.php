<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Services\StoreOperationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockOutController extends Controller
{
    public function __construct(private StoreOperationService $service)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $storeId = $request->user()->store_id;

        $data = $request->validate([
            // the product must already be in THIS store's stock
            'product_id' => ['required', 'integer', Rule::exists('store_stock', 'product_id')->where('store_id', $storeId)],
            'quantity'   => ['required', 'integer', 'min:1', 'max:1000000'],
            'reason'     => ['required', Rule::in(['sold', 'used', 'other'])],
            'note'       => ['nullable', 'string', 'max:255'],
        ]);

        $movement = $this->service->stockOut(
            $request->user(), $data['product_id'], $data['quantity'], $data['reason'], $data['note'] ?? null
        );

        return response()->json([
            'message' => "Stock updated. Remaining in your store: {$movement->balance_after}.",
            'data'    => $movement,
        ], 201);
    }
}