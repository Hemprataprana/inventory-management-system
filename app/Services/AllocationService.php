<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Models\Allocation;
use App\Models\Product;
use App\Models\Store;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AllocationService
{
    public function __construct(private StockService $stock)
    {
    }

    /** Admin creates an allocation: warehouse stock goes down, status is pending */
    public function create(int $storeId, array $items, ?string $note, User $admin): Allocation
    {
        // merge duplicate products, then sort by product id: locks are always taken in the same order
        $lines = collect($items)
            ->groupBy('product_id')
            ->map(fn ($group, $productId) => [
                'product_id' => (int) $productId,
                'quantity'   => (int) $group->sum('quantity'),
            ])
            ->sortKeys()
            ->values();

        return DB::transaction(function () use ($storeId, $lines, $note, $admin) {
            $store = Store::findOrFail($storeId);

            if (! $store->is_active) {
                throw new BusinessRuleException('This store is inactive and cannot receive stock.');
            }

            $allocation = Allocation::create([
                'store_id'     => $storeId,
                'status'       => 'pending',
                'note'         => $note,
                'allocated_by' => $admin->id,
            ]);
            $allocation->update(['reference_no' => 'ALC-' . str_pad((string) $allocation->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($lines as $line) {
                $allocation->items()->create($line);

                try {
                    $this->stock->removeFromWarehouse(
                        $line['product_id'],
                        $line['quantity'],
                        'allocate',
                        $admin->id,
                        ['note' => 'Allocation ' . $allocation->reference_no . ' to ' . $store->name],
                        $allocation
                    );
                } catch (InsufficientStockException $e) {
                    $name = Product::withTrashed()->whereKey($line['product_id'])->value('name');
                    // throwing inside the transaction rolls back everything done so far
                    throw new InsufficientStockException($name . ': ' . $e->getMessage());
                }
            }

            return $allocation->load(['store:id,name,code', 'items.product:id,name,sku,unit']);
        });
    }

    /** Store confirms it physically received everything: store stock goes up */
    public function receive(int $allocationId, User $storeUser): Allocation
    {
        return DB::transaction(function () use ($allocationId, $storeUser) {
            $allocation = $this->lockPending($allocationId);

            foreach ($allocation->items()->orderBy('product_id')->get() as $item) {
                $this->stock->addToStore(
                    $allocation->store_id,
                    $item->product_id,
                    $item->quantity,
                    'receive',
                    $storeUser->id,
                    ['note' => 'Received ' . $allocation->reference_no],
                    $allocation
                );
            }

            $allocation->update([
                'status'    => 'received',
                'closed_by' => $storeUser->id,
                'closed_at' => now(),
            ]);

            $this->syncRequest($allocation, 'fulfilled');

            return $allocation;
        });
    }

    /** Admin cancels a pending allocation: stock returns to the warehouse */
    public function cancel(int $allocationId, string $reason, User $admin): Allocation
    {
        return $this->returnToWarehouse($allocationId, 'cancelled', $reason, $admin);
    }

    /** Store rejects a pending allocation: stock returns to the warehouse */
    public function reject(int $allocationId, string $reason, User $storeUser): Allocation
    {
        return $this->returnToWarehouse($allocationId, 'rejected', $reason, $storeUser);
    }

    private function returnToWarehouse(int $allocationId, string $status, string $reason, User $user): Allocation
    {
        return DB::transaction(function () use ($allocationId, $status, $reason, $user) {
            $allocation = $this->lockPending($allocationId);

            foreach ($allocation->items()->orderBy('product_id')->get() as $item) {
                $this->stock->addToWarehouse(
                    $item->product_id,
                    $item->quantity,
                    'return',
                    $user->id,
                    ['note' => ucfirst($status) . ' ' . $allocation->reference_no . ': ' . $reason],
                    $allocation
                );
            }

            $allocation->update([
                'status'      => $status,
                'status_note' => $reason,
                'closed_by'   => $user->id,
                'closed_at'   => now(),
            ]);

            $this->syncRequest($allocation, $status, $reason);

            return $allocation;
        });
    }

    /** If this allocation came from a stock request, keep the request in step with it */
    private function syncRequest(Allocation $allocation, string $outcome, ?string $reason = null): void
    {
        $request = StockRequest::where('allocation_id', $allocation->id)->lockForUpdate()->first();

        if (! $request) {
            return;
        }

        if ($outcome === 'fulfilled') {
            $request->update(['status' => 'fulfilled']);
            return;
        }

        // the allocation was cancelled or rejected: the stock is back, so the request is open again
        $request->items()->update(['approved_quantity' => 0]);
        $request->update([
            'status'        => 'pending',
            'allocation_id' => null,
            'reviewed_by'   => null,
            'reviewed_at'   => null,
            'admin_note'    => "Allocation {$allocation->reference_no} was {$outcome}: {$reason}. Please review this request again.",
        ]);
    }

    /** Lock the row so two people can't close the same allocation at the same time */
    private function lockPending(int $allocationId): Allocation
    {
        $allocation = Allocation::whereKey($allocationId)->lockForUpdate()->firstOrFail();

        if ($allocation->status !== 'pending') {
            throw new BusinessRuleException("This allocation is already {$allocation->status}.");
        }

        return $allocation;
    }
}