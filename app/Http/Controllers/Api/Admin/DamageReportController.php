<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DamageReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DamageReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);

        $reports = DamageReport::with(['store:id,name,code', 'product:id,name,sku,unit', 'reporter:id,name'])
            ->when($request->store_id, fn ($q, $id) => $q->where('store_id', $id))
            ->when($request->type, fn ($q, $type) => $q->where('type', $type))
            ->when($request->q, function ($query, $term) {
                $query->whereHas('product', function ($p) use ($term) {
                    $p->where(function ($w) use ($term) {
                        $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                    });
                });
            })
            ->when($request->from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate($perPage);

        return response()->json($reports);
    }
}