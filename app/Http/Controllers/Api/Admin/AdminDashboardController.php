<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\Allocation;
use App\Models\StockRequest;
use Illuminate\Http\JsonResponse;
class AdminDashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'stores' => Store::count(),
            'active_stores' => Store::where('is_active', true)->count(),
            'store_users' => User::where('role', 'store')->where('status', 'approved')->count(),
            'pending_users' => User::where('role', 'store')->where('status', 'pending')->count(),
            'products' => Product::count(),
            'categories' => Category::count(),
            'pending_requests' => StockRequest::where('status', 'pending')->count(),
            'pending_allocations' => Allocation::where('status', 'pending')->count(),
        ]);
    }
}