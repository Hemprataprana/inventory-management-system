<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ReportService;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    /* ---------------- Tables ---------------- */

    public function stock(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 10), 5), 50);

        $page = $this->reports->stockQuery($request->only(['q', 'category_id', 'level']))->paginate($perPage);
        $page->through(fn ($p) => $this->reports->stockItem($p));

        return response()->json($page);
    }

    public function stores(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return response()->json(['data' => $this->reports->storeRows($request->from, $request->to)->values()]);
    }

    /* ---------------- Exports ---------------- */

    public function exportStock(Request $request): Response
    {
        $format = $this->format($request);

        $items = $this->reports->stockQuery($request->only(['q', 'category_id', 'level']))
            ->limit(20000)->get()
            ->map(fn ($p) => $this->reports->stockItem($p));

        [$headings, $rows] = $this->reports->stockExport($items);

        return $this->reports->download($format, 'Stock report', 'All products, current quantities', $headings, $rows, 'stock-report');
    }

    public function exportStores(Request $request): Response
    {
        $format = $this->format($request);
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        [$headings, $rows] = $this->reports->storeExport($this->reports->storeRows($request->from, $request->to));

        $period = ($request->from || $request->to)
            ? 'Movements from ' . ($request->from ?: 'start') . ' to ' . ($request->to ?: 'today')
            : 'Movements for all time';

        return $this->reports->download($format, 'Store-wise report', $period, $headings, $rows, 'store-report');
    }

    public function exportMovements(Request $request): Response
    {
        $format = $this->format($request);
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $movements = $this->reports
            ->movementQuery($request->only(['product_id', 'store_id', 'location', 'q', 'type', 'direction', 'from', 'to']))
            ->limit(20000)->get();

        [$headings, $rows] = $this->reports->movementExport($movements);

        return $this->reports->download($format, 'Stock ledger', $movements->count() . ' movement(s)', $headings, $rows, 'stock-ledger');
    }

    /* ---------------- Charts ---------------- */

    public function chartStockByCategory(): JsonResponse
    {
        $rows = DB::table('categories')
            ->leftJoin('products', function ($join) {
                $join->on('products.category_id', '=', 'categories.id')->whereNull('products.deleted_at');
            })
            ->leftJoin('warehouse_stock', 'warehouse_stock.product_id', '=', 'products.id')
            ->leftJoin(
                DB::raw('(SELECT product_id, SUM(quantity) AS qty FROM store_stock GROUP BY product_id) AS ss'),
                'ss.product_id', '=', 'products.id'
            )
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.name')
            ->selectRaw('categories.name, COALESCE(SUM(warehouse_stock.quantity), 0) AS warehouse, COALESCE(SUM(ss.qty), 0) AS stores')
            ->get();

        return response()->json([
            'labels'    => $rows->pluck('name'),
            'warehouse' => $rows->pluck('warehouse')->map(fn ($v) => (int) $v),
            'stores'    => $rows->pluck('stores')->map(fn ($v) => (int) $v),
        ]);
    }

    public function chartAllocations(Request $request): JsonResponse
    {
        $days = $this->days($request);
        $start = now()->subDays($days - 1)->startOfDay();

        $rows = DB::table('allocations')
            ->join('allocation_items', 'allocation_items.allocation_id', '=', 'allocations.id')
            ->whereIn('allocations.status', ['pending', 'received'])   // cancelled and rejected stock came back
            ->whereDate('allocations.created_at', '>=', $start->toDateString())
            ->selectRaw('DATE(allocations.created_at) AS day, COUNT(DISTINCT allocations.id) AS allocations, SUM(allocation_items.quantity) AS units')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $labels = $units = $counts = [];
        foreach (CarbonPeriod::create($start, now()->startOfDay()) as $date) {
            $key = $date->format('Y-m-d');
            $labels[] = $key;
            $units[]  = (int) ($rows[$key]->units ?? 0);
            $counts[] = (int) ($rows[$key]->allocations ?? 0);
        }

        return response()->json(['labels' => $labels, 'units' => $units, 'allocations' => $counts]);
    }

    public function chartTopProducts(Request $request): JsonResponse
    {
        $days = $this->days($request);
        $start = now()->subDays($days - 1)->startOfDay()->toDateString();
        $sold = $request->input('metric') === 'sold';

        $query = DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->whereDate('stock_movements.created_at', '>=', $start);

        if ($sold) {
            $query->where('stock_movements.type', 'sale')
                  ->selectRaw('products.name, SUM(stock_movements.quantity) AS units');
        } else {
            // net of allocations that were cancelled or rejected (they come back as "return")
            $query->whereNull('stock_movements.store_id')
                  ->whereIn('stock_movements.type', ['allocate', 'return'])
                  ->selectRaw("products.name, SUM(CASE WHEN stock_movements.type = 'allocate' THEN stock_movements.quantity ELSE -stock_movements.quantity END) AS units");
        }

        $rows = $query->groupBy('products.id', 'products.name')
            ->havingRaw('units > 0')
            ->orderByDesc('units')
            ->limit(5)
            ->get();

        return response()->json([
            'labels' => $rows->pluck('name'),
            'units'  => $rows->pluck('units')->map(fn ($v) => (int) $v),
        ]);
    }

    /* ---------------- Alerts ---------------- */

    public function alerts(): JsonResponse
    {
        $warehouse = DB::table('warehouse_stock')
            ->join('products', 'products.id', '=', 'warehouse_stock.product_id')
            ->whereNull('products.deleted_at')
            ->where('products.is_active', true)
            ->whereColumn('warehouse_stock.quantity', '<=', 'products.reorder_level')
            ->orderBy('warehouse_stock.quantity')
            ->orderBy('products.name')
            ->select('products.id', 'products.name', 'products.unit', 'products.reorder_level', 'warehouse_stock.quantity');

        $stores = DB::table('store_stock')
            ->join('products', 'products.id', '=', 'store_stock.product_id')
            ->join('stores', 'stores.id', '=', 'store_stock.store_id')
            ->whereNull('products.deleted_at')
            ->where('products.is_active', true)
            ->where('stores.is_active', true)
            ->whereColumn('store_stock.quantity', '<=', 'products.reorder_level')
            ->orderBy('store_stock.quantity')
            ->orderBy('stores.name')
            ->select('stores.name AS store', 'products.name AS product', 'products.unit', 'products.reorder_level', 'store_stock.quantity');

        return response()->json([
            'warehouse_total' => (clone $warehouse)->count(),
            'warehouse'       => $warehouse->limit(8)->get(),
            'stores_total'    => (clone $stores)->count(),
            'stores'          => $stores->limit(8)->get(),
        ]);
    }

    /* ---------------- Helpers ---------------- */

    private function format(Request $request): string
    {
        return $request->validate(['format' => ['required', Rule::in(['csv', 'pdf'])]])['format'];
    }

    private function days(Request $request): int
    {
        $days = (int) $request->input('days', 30);

        return in_array($days, [7, 30, 90], true) ? $days : 30;
    }
}