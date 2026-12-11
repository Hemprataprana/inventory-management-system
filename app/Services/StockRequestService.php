<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\StockRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StockRequestService
{
    public function __construct(private AllocationService $allocations)
    {
    }

    /** Store raises a request */
    public function create(User $user, array $items, string $urgency, ?string $note): StockRequest
    {
        $lines = collect($items)
            ->groupBy('product_id')
            ->map(fn ($group, $productId) => [
                'product_id' => (int) $productId,
                'quantity'   => (int) $group->sum('quantity'),
            ])
            ->sortKeys()
            ->values();

        return DB::transaction(function () use ($user, $lines, $urgency, $note) {
            $request = StockRequest::create([
                'store_id'     => $user->store_id,
                'status'       => 'pending',
                'urgency'      => $urgency,
                'note'         => $note,
                'requested_by' => $user->id,
            ]);
            $request->update(['reference_no' => 'REQ-' . str_pad((string) $request->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($lines as $line) {
                $request->items()->create($line);
            }

            return $request->load('items.product:id,name,sku,unit');
        });
    }

    /** Store withdraws its own pending request */
    public function cancel(int $id): StockRequest
    {
        return DB::transaction(function () use ($id) {
            $request = $this->lockPending($id);
            $request->update(['status' => 'cancelled']);

            return $request;
        });
    }

    /** Admin says no */
    public function reject(int $id, string $reason, User $admin): StockRequest
    {
        return DB::transaction(function () use ($id, $reason, $admin) {
            $request = $this->lockPending($id);

            $request->update([
                'status'      => 'rejected',
                'admin_note'  => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $request;
        });
    }

    /**
     * Admin approves with a quantity per item and the allocation is created in the same step.
     * $approved: [['product_id' => 1, 'approved_quantity' => 6], ...]
     */
    public function approve(int $id, array $approved, ?string $adminNote, User $admin): StockRequest
    {
        return DB::transaction(function () use ($id, $approved, $adminNote, $admin) {
            $request = $this->lockPending($id);
            $items = $request->items()->with('product')->get();
            $byProduct = collect($approved)->pluck('approved_quantity', 'product_id');

            if ($byProduct->count() !== $items->count() || $items->contains(fn ($i) => ! $byProduct->has($i->product_id))) {
                throw new BusinessRuleException('Please set an approved quantity for every item.');
            }

            $lines = [];
            $full = true;

            foreach ($items as $item) {
                $qty = (int) $byProduct[$item->product_id];
                $name = $item->product?->name ?? 'Product';

                if ($qty > $item->quantity) {
                    throw new BusinessRuleException("{$name}: approved quantity cannot be higher than the requested {$item->quantity}.");
                }

                if ($qty > 0 && (! $item->product || $item->product->trashed() || ! $item->product->is_active)) {
                    throw new BusinessRuleException("{$name} is inactive and cannot be allocated.");
                }

                if ($qty !== $item->quantity) {
                    $full = false;
                }

                if ($qty > 0) {
                    $lines[] = ['product_id' => $item->product_id, 'quantity' => $qty];
                }
            }

            if (! $lines) {
                throw new BusinessRuleException('Approve at least one item, or reject the request.');
            }

            // fails with a clear message (and rolls back this whole approval) if the warehouse is short
            $allocation = $this->allocations->create(
                $request->store_id,
                $lines,
                "For request {$request->reference_no}" . ($adminNote ? ": {$adminNote}" : ''),
                $admin
            );

            foreach ($items as $item) {
                $item->update(['approved_quantity' => (int) $byProduct[$item->product_id]]);
            }

            $request->update([
                'status'        => $full ? 'approved' : 'partially_approved',
                'admin_note'    => $adminNote,
                'reviewed_by'   => $admin->id,
                'reviewed_at'   => now(),
                'allocation_id' => $allocation->id,
            ]);

            return $request->load('allocation:id,reference_no');
        });
    }

    private function lockPending(int $id): StockRequest
    {
        $request = StockRequest::whereKey($id)->lockForUpdate()->firstOrFail();

        if ($request->status !== 'pending') {
            throw new BusinessRuleException('This request is already ' . str_replace('_', ' ', $request->status) . '.');
        }

        return $request;
    }
}