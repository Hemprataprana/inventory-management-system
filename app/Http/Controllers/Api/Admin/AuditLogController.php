<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'area' => ['nullable', Rule::in(['auth', 'user', 'store', 'category', 'product', 'warehouse', 'allocation', 'request', 'stock', 'profile'])],
            'role' => ['nullable', Rule::in(['admin', 'store'])],
            'from' => ['nullable', 'date'],
            'to'   => ['nullable', 'date'],
        ]);
        $perPage = min(max((int) $request->input('per_page', 15), 5), 50);
        $logs = AuditLog::query()
            ->when($request->q, function ($query, $term) {
                $query->where(function ($w) use ($term) {
                    $w->where('description', 'like', "%{$term}%")->orWhere('user_name', 'like', "%{$term}%");
                });
            })
            ->when($request->area, fn ($q, $area) => $q->where('action', 'like', $area . '.%'))
            ->when($request->role, fn ($q, $role) => $q->where('user_role', $role))
            ->when($request->from, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate($perPage, ['id', 'created_at', 'user_id', 'user_name', 'user_role', 'action', 'description', 'subject_type', 'subject_id', 'ip_address']);
        return response()->json($logs);
    }
}