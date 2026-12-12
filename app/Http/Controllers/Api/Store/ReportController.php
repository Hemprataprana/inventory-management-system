<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\StoreStock;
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

    /** Stock in and out of the user's own store, per day */
    public function chartMovements(Request $request): JsonResponse
    {
        $days = in_array((int) $request->input('days', 30), [7, 30, 90], true) ? (int) $request->input('days', 30) : 30;
        $start = now()->subDays($days - 1)->startOfDay();

        $rows = DB::table('stock_movements')
            ->where('store_id', $request->user()->store_id)
            ->whereDate('created_at', '>=', $start->toDateString())
            ->selectRaw("
                DATE(created_at) AS day,
                COALESCE(SUM(CASE WHEN type = 'receive' THEN quantity ELSE 0 END), 0) AS received,
                COALESCE(SUM(CASE WHEN type = 'sale' THEN quantity ELSE 0 END), 0) AS sold,
                COALESCE(SUM(CASE WHEN type = 'damage' THEN quantity ELSE 0 END), 0) AS written_off
            ")
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $labels = $received = $sold = $written = [];
        foreach (CarbonPeriod::create($start, now()->startOfDay()) as $date) {
            $key = $date->format('Y-m-d');
            $labels[]   = $key;
            $received[] = (int) ($rows[$key]->received ?? 0);
            $sold[]     = (int) ($rows[$key]->sold ?? 0);
            $written[]  = (int) ($rows[$key]->written_off ?? 0);
        }

        return response()->json([
            'labels' => $labels, 'received' => $received, 'sold' => $sold, 'written_off' => $written,
        ]);
    }

    public function alerts(Request $request): JsonResponse
    {
        $base = StoreStock::where('store_id', $request->user()->store_id)
            ->whereHas('product', fn ($p) => $p->where('is_active', true)
                ->whereColumn('store_stock.quantity', '<=', 'products.reorder_level'));

        $items = (clone $base)->with('product:id,name,sku,unit,reorder_level')
            ->orderBy('quantity')->limit(10)->get()
            ->map(fn ($s) => [
                'product'       => $s->product->name,
                'unit'          => $s->product->unit,
                'quantity'      => $s->quantity,
                'reorder_level' => $s->product->reorder_level,
            ]);

        return response()->json(['total' => (clone $base)->count(), 'items' => $items]);
    }

    public function exportStock(Request $request): Response
    {
        $format = $request->validate(['format' => ['required', Rule::in(['csv', 'pdf'])]])['format'];
        $level = $request->input('level');

        $stock = StoreStock::where('store_id', $request->user()->store_id)
            ->whereHas('product')
            ->with(['product:id,name,sku,unit,price,reorder_level,category_id', 'product.category:id,name'])
            ->when($request->q, function ($query, $term) {
                $query->whereHas('product', function ($p) use ($term) {
                    $p->where(function ($w) use ($term) {
                        $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                    });
                });
            })
            ->when($level === 'out', fn ($q) => $q->where('quantity', 0))
            ->when($level === 'low', fn ($q) => $q->where('quantity', '>', 0)->whereHas(
                'product', fn ($p) => $p->whereColumn('store_stock.quantity', '<=', 'products.reorder_level')
            ))
            ->when($level === 'in', fn ($q) => $q->whereHas(
                'product', fn ($p) => $p->whereColumn('store_stock.quantity', '>', 'products.reorder_level')
            ))
            ->limit(20000)
            ->get()
            ->sortBy(fn ($s) => $s->product->name)
            ->values();

        $headings = ['Product', 'SKU', 'Category', 'Unit', 'Price (INR)', 'Quantity', 'Reorder level', 'Status', 'Value (INR)'];

        $rows = $stock->map(function ($s) {
            $p = $s->product;
            $status = $s->quantity === 0 ? 'Out of stock' : ($s->quantity <= $p->reorder_level ? 'Low' : 'In stock');

            return [$p->name, $p->sku, $p->category?->name, $p->unit, (float) $p->price, $s->quantity,
                    $p->reorder_level, $status, round($s->quantity * (float) $p->price, 2)];
        })->all();

        if ($rows) {
            $rows[] = ['TOTAL', '', '', '', '', $stock->sum('quantity'), '', '', round(array_sum(array_column($rows, 8)), 2)];
        }

        return $this->reports->download($format, 'My stock', $request->user()->store->name, $headings, $rows, 'my-stock');
    }

    public function exportMovements(Request $request): Response
    {
        $format = $request->validate([
            'format' => ['required', Rule::in(['csv', 'pdf'])],
            'from'   => ['nullable', 'date'],
            'to'     => ['nullable', 'date'],
        ])['format'];

        $filters = $request->only(['q', 'type', 'direction', 'from', 'to']);
        $filters['store_id'] = $request->user()->store_id;      // always the user's own store

        $movements = $this->reports->movementQuery($filters)->limit(20000)->get();

        [$headings, $rows] = $this->reports->movementExport($movements);

        return $this->reports->download($format, 'Stock history', $request->user()->store->name, $headings, $rows, 'stock-history');
    }
}