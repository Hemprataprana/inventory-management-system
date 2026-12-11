<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    public function addToWarehouse(
        int $productId,
        int $quantity,
        string $type,
        ?int $userId,
        array $extra = [],
        ?Model $reference = null
    ): StockMovement {
        return $this->changeWarehouse($productId, 'in', $quantity, $type, $userId, $extra, $reference);
    }

    public function removeFromWarehouse(
        int $productId,
        int $quantity,
        string $type,
        ?int $userId,
        array $extra = [],
        ?Model $reference = null
    ): StockMovement {
        return $this->changeWarehouse($productId, 'out', $quantity, $type, $userId, $extra, $reference);
    }

    private function changeWarehouse(
        int $productId,
        string $direction,
        int $quantity,
        string $type,
        ?int $userId,
        array $extra,
        ?Model $reference
    ): StockMovement {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }

        return DB::transaction(function () use ($productId, $direction, $quantity, $type, $userId, $extra, $reference) {
            // make sure the row exists, then re-read it with a lock so concurrent requests queue up
            $row = WarehouseStock::firstOrCreate(['product_id' => $productId], ['quantity' => 0]);
            $stock = WarehouseStock::whereKey($row->id)->lockForUpdate()->firstOrFail();

            $newQuantity = $direction === 'in'
                ? $stock->quantity + $quantity
                : $stock->quantity - $quantity;

            if ($newQuantity < 0) {
                throw new InsufficientStockException(
                    "Not enough stock. Available: {$stock->quantity}, requested: {$quantity}."
                );
            }

            $stock->update(['quantity' => $newQuantity]);

            return StockMovement::create([
                'product_id'     => $productId,
                'store_id'       => null,                // null means the central warehouse
                'type'           => $type,
                'direction'      => $direction,
                'quantity'       => $quantity,
                'balance_after'  => $newQuantity,
                'supplier'       => $extra['supplier'] ?? null,
                'batch_no'       => $extra['batch_no'] ?? null,
                'note'           => $extra['note'] ?? null,
                'created_by'     => $userId,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id'   => $reference?->getKey(),
            ]);
        });
    }
}