<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;


class ReportService
{
    private const TYPE_LABELS = [
        'purchase' => 'Purchase',
        'adjust' => 'Adjustment',
        'allocate' => 'Allocation',
        'receive' => 'Store receipt',
        'sale' => 'Sale / use',
        'damage' => 'Damage / expiry',
        'return' => 'Return',
    ];

    /* ---------------- Stock report ---------------- */

    public function stockQuery(array $f): Builder
    {
        $level = $f['level'] ?? null;

        return Product::with(['category:id,name', 'warehouseStock:id,product_id,quantity'])
            ->withSum('storeStock as stores_quantity', 'quantity')
            ->when($f['q'] ?? null, function ($query, $term) {
                $query->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                });
            })
            ->when($f['category_id'] ?? null, fn($q, $id) => $q->where('category_id', $id))
            ->when($level === 'out', fn($q) => $q->whereHas(
                'warehouseStock',
                fn($w) => $w->where('quantity', 0)
            ))
            ->when($level === 'low', fn($q) => $q->whereHas(
                'warehouseStock',
                fn($w) => $w->where('quantity', '>', 0)->whereColumn('warehouse_stock.quantity', '<=', 'products.reorder_level')
            ))
            ->when($level === 'in', fn($q) => $q->whereHas(
                'warehouseStock',
                fn($w) => $w->whereColumn('warehouse_stock.quantity', '>', 'products.reorder_level')
            ))
            ->orderBy('name');
    }

    public function stockItem(Product $p): array
    {
        $warehouse = (int) ($p->warehouseStock?->quantity ?? 0);
        $stores = (int) ($p->stores_quantity ?? 0);
        $status = $warehouse === 0 ? 'Out of stock' : ($warehouse <= $p->reorder_level ? 'Low' : 'In stock');

        return [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'category' => $p->category?->name,
            'unit' => $p->unit,
            'price' => (float) $p->price,
            'warehouse_qty' => $warehouse,
            'stores_qty' => $stores,
            'total_qty' => $warehouse + $stores,
            'reorder_level' => $p->reorder_level,
            'status' => $status,
            'value' => round(($warehouse + $stores) * (float) $p->price, 2),
        ];
    }

    /** @return array{0: array, 1: array} headings and rows */
    public function stockExport(Collection $items): array
    {
        $headings = [
            'Product',
            'SKU',
            'Category',
            'Unit',
            'Price (INR)',
            'In warehouse',
            'In stores',
            'Total quantity',
            'Reorder level',
            'Warehouse status',
            'Stock value (INR)'
        ];

        $rows = $items->map(fn($i) => [
            $i['name'],
            $i['sku'],
            $i['category'],
            $i['unit'],
            $i['price'],
            $i['warehouse_qty'],
            $i['stores_qty'],
            $i['total_qty'],
            $i['reorder_level'],
            $i['status'],
            $i['value'],
        ])->values()->all();

        if ($rows) {
            $rows[] = [
                'TOTAL',
                '',
                '',
                '',
                '',
                $items->sum('warehouse_qty'),
                $items->sum('stores_qty'),
                $items->sum('total_qty'),
                '',
                '',
                round($items->sum('value'), 2)
            ];
        }

        return [$headings, $rows];
    }

    /* ---------------- Store-wise report ---------------- */

    public function storeRows(?string $from, ?string $to): Collection
    {
        $stores = Store::orderBy('name')->get(['id', 'name', 'code', 'is_active']);

        $stock = DB::table('store_stock')
            ->join('products', 'products.id', '=', 'store_stock.product_id')
            ->whereNull('products.deleted_at')
            ->selectRaw('
                store_stock.store_id,
                COALESCE(SUM(store_stock.quantity > 0), 0) AS items,
                COALESCE(SUM(store_stock.quantity), 0) AS units,
                COALESCE(SUM(store_stock.quantity * products.price), 0) AS value,
                COALESCE(SUM(store_stock.quantity > 0 AND store_stock.quantity <= products.reorder_level), 0) AS low,
                COALESCE(SUM(store_stock.quantity = 0), 0) AS sold_out
            ')
            ->groupBy('store_stock.store_id')
            ->get()
            ->keyBy('store_id');

        $flows = DB::table('stock_movements')
            ->whereNotNull('store_id')
            ->when($from, fn($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn($q) => $q->whereDate('created_at', '<=', $to))
            ->selectRaw("
                store_id,
                COALESCE(SUM(CASE WHEN type = 'receive' THEN quantity ELSE 0 END), 0) AS received,
                COALESCE(SUM(CASE WHEN type = 'sale' THEN quantity ELSE 0 END), 0) AS sold,
                COALESCE(SUM(CASE WHEN type = 'damage' THEN quantity ELSE 0 END), 0) AS written_off
            ")
            ->groupBy('store_id')
            ->get()
            ->keyBy('store_id');

        return $stores->map(function ($s) use ($stock, $flows) {
            $st = $stock->get($s->id);
            $fl = $flows->get($s->id);

            return [
                'id' => $s->id,
                'name' => $s->name,
                'code' => $s->code,
                'is_active' => (bool) $s->is_active,
                'items' => (int) ($st->items ?? 0),
                'units' => (int) ($st->units ?? 0),
                'value' => round((float) ($st->value ?? 0), 2),
                'low' => (int) ($st->low ?? 0),
                'sold_out' => (int) ($st->sold_out ?? 0),
                'received' => (int) ($fl->received ?? 0),
                'sold' => (int) ($fl->sold ?? 0),
                'written_off' => (int) ($fl->written_off ?? 0),
            ];
        });
    }

    public function storeExport(Collection $items): array
    {
        $headings = [
            'Store',
            'Code',
            'Active',
            'Items in stock',
            'Units in stock',
            'Stock value (INR)',
            'Low stock items',
            'Sold-out items',
            'Received (units)',
            'Sold or used (units)',
            'Damaged or expired (units)'
        ];

        $rows = $items->map(fn($i) => [
            $i['name'],
            $i['code'],
            $i['is_active'] ? 'Yes' : 'No',
            $i['items'],
            $i['units'],
            $i['value'],
            $i['low'],
            $i['sold_out'],
            $i['received'],
            $i['sold'],
            $i['written_off'],
        ])->values()->all();

        if ($rows) {
            $rows[] = [
                'TOTAL',
                '',
                '',
                $items->sum('items'),
                $items->sum('units'),
                round($items->sum('value'), 2),
                $items->sum('low'),
                $items->sum('sold_out'),
                $items->sum('received'),
                $items->sum('sold'),
                $items->sum('written_off')
            ];
        }

        return [$headings, $rows];
    }

    /* ---------------- Movements ---------------- */

    public function movementQuery(array $f): Builder
    {
        return StockMovement::with(['product:id,name,sku,unit', 'store:id,name,code', 'creator:id,name'])
            ->when($f['product_id'] ?? null, fn($q, $id) => $q->where('product_id', $id))
            ->when($f['store_id'] ?? null, fn($q, $id) => $q->where('store_id', $id))
            ->when(($f['location'] ?? null) === 'warehouse', fn($q) => $q->whereNull('store_id'))
            ->when($f['q'] ?? null, function ($query, $term) {
                $query->whereHas('product', function ($p) use ($term) {
                    $p->where(function ($w) use ($term) {
                        $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%");
                    });
                });
            })
            ->when($f['type'] ?? null, fn($q, $type) => $q->where('type', $type))
            ->when($f['direction'] ?? null, fn($q, $dir) => $q->where('direction', $dir))
            ->when($f['from'] ?? null, fn($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($f['to'] ?? null, fn($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id');
    }

    public function movementExport(Collection $movements): array
    {
        $headings = [
            'Date and time',
            'Product',
            'SKU',
            'Type',
            'Direction',
            'Quantity',
            'Balance after',
            'Location',
            'By',
            'Supplier',
            'Batch',
            'Note'
        ];
        $rows = $movements->map(fn($m) => [
            $m->created_at->format('Y-m-d H:i'),
            $m->product?->name,
            $m->product?->sku,
            self::TYPE_LABELS[$m->type] ?? $m->type,
            $m->direction === 'in' ? 'In' : 'Out',
            $m->quantity,
            $m->balance_after,
            $m->store?->name ?? 'Warehouse',
            $m->creator?->name,
            $m->supplier,
            $m->batch_no,
            $m->note,
        ])->values()->all();
        return [$headings, $rows];
    }
    public function download(string $format, string $title, string $subtitle, array $headings, array $rows, string $fileBase): Response
    {
        $file = $fileBase . '-' . now()->format('Ymd-His');
        if ($format === 'pdf') {
            if (count($rows) > 1000) {
                throw new BusinessRuleException('Too many rows for a PDF (maximum 1000). Use CSV or narrow the filters.');
            }
            return Pdf::loadView('reports.pdf', compact('title', 'subtitle', 'headings', 'rows'))
                ->setPaper('a4', 'landscape')
                ->download($file . '.pdf');
        }
        // CSV: streamed row by row, so even large exports use very little memory
        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM: Excel then reads accents and symbols correctly
            fputcsv($out, $headings, ',', '"', '\\');
            foreach ($this->safeRows($rows) as $row) {
                fputcsv($out, $row, ',', '"', '\\');
            }
            fclose($out);
        }, $file . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Text starting with = + - @ would run as a formula in Excel, so we force it to stay text */
    private function safeRows(array $rows): array
    {
        return array_map(
            fn($row) => array_map(
                fn($cell) => (is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell)) ? "'" . $cell : $cell,
                $row
            ),
            $rows
        );
    }
}