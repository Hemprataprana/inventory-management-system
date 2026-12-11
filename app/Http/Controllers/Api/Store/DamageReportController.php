<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Services\StoreOperationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DamageReportController extends Controller
{
    public function __construct(private StoreOperationService $service)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $storeId = $request->user()->store_id;

        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('store_stock', 'product_id')->where('store_id', $storeId)],
            'quantity'   => ['required', 'integer', 'min:1', 'max:1000000'],
            'type'       => ['required', Rule::in(['damaged', 'expired'])],
            'note'       => ['nullable', 'string', 'max:500'],
        ]);

        $report = $this->service->reportDamage(
            $request->user(), $data['product_id'], $data['quantity'], $data['type'], $data['note'] ?? null
        );

        return response()->json([
            'message' => "Report saved. {$report->quantity} item(s) removed from your stock.",
            'data'    => $report,
        ], 201);
    }
}