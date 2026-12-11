<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\StockMovement;
use App\Models\StoreStock;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    /* ---------------- Warehouse ---------------- */

    public function addToWarehouse(int $productId, int $quantity, string $type, ?int $userId, array $extra = [], ?Model $reference = null): StockMovement
    {
        return $this->changeWarehouse($productId, 'in', $quantity, $type, $userId, $extra, $reference);
    }

    public function removeFromWarehouse(int $productId, int $quantity, string $type, ?int $userId, array $extra = [], ?Model $reference = null): StockMovement
    {
        return $this->changeWarehouse($productId, 'out', $quantity, $type, $userId, $extra, $reference);
    }

    /* ---------------- Stores ---------------- */

    public function addToStore(int $storeId, int $productId, int $quantity, string $type, ?int $userId, array $extra = [], ?Model $reference = null): StockMovement
    {
        return $this->changeStore($storeId, $productId, 'in', $quantity, $type, $userId, $extra, $reference);
    }

    public function removeFromStore(int $storeId, int $productId, int $quantity, string $type, ?int $userId, array $extra = [], ?Model $reference = null): StockMovement
    {
        return $this->changeStore($storeId, $productId, 'out', $quantity, $type, $userId, $extra, $reference);
    }

    /* ---------------- Internals ---------------- */

    private function changeWarehouse(int $productId, string $direction, int $quantity, string $type, ?int $userId, array $extra, ?Model $reference): StockMovement
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($productId, $direction, $quantity, $type, $userId, $extra, $reference) {
            $row = WarehouseStock::firstOrCreate(['product_id' => $productId], ['quantity' => 0]);
            $stock = WarehouseStock::whereKey($row->id)->lockForUpdate()->firstOrFail();

            $newQuantity = $direction === 'in' ? $stock->quantity + $quantity : $stock->quantity - $quantity;

            if ($newQuantity < 0) {
                throw new InsufficientStockException(
                    "Not enough stock. Available: {$stock->quantity}, requested: {$quantity}."
                );
            }

            $stock->update(['quantity' => $newQuantity]);

            return $this->record(null, $productId, $type, $direction, $quantity, $newQuantity, $userId, $extra, $reference);
        });
    }

    private function changeStore(int $storeId, int $productId, string $direction, int $quantity, string $type, ?int $userId, array $extra, ?Model $reference): StockMovement
    {
        $this->assertPositive($quantity);

        return DB::transaction(function () use ($storeId, $productId, $direction, $quantity, $type, $userId, $extra, $reference) {
            $row = StoreStock::firstOrCreate(
                ['store_id' => $storeId, 'product_id' => $productId],
                ['quantity' => 0]
            );
            $stock = StoreStock::whereKey($row->id)->lockForUpdate()->firstOrFail();

            $newQuantity = $direction === 'in' ? $stock->quantity + $quantity : $stock->quantity - $quantity;

            if ($newQuantity < 0) {
                throw new InsufficientStockException(
                    "Not enough stock in the store. Available: {$stock->quantity}, requested: {$quantity}."
                );
            }

            $stock->update(['quantity' => $newQuantity]);

            return $this->record($storeId, $productId, $type, $direction, $quantity, $newQuantity, $userId, $extra, $reference);
        });
    }

    private function record(?int $storeId, int $productId, string $type, string $direction, int $quantity, int $balanceAfter, ?int $userId, array $extra, ?Model $reference): StockMovement
    {
        return StockMovement::create([
            'product_id'     => $productId,
            'store_id'       => $storeId,            // null means the central warehouse
            'type'           => $type,
            'direction'      => $direction,
            'quantity'       => $quantity,
            'balance_after'  => $balanceAfter,
            'supplier'       => $extra['supplier'] ?? null,
            'batch_no'       => $extra['batch_no'] ?? null,
            'note'           => $extra['note'] ?? null,
            'created_by'     => $userId,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id'   => $reference?->getKey(),
        ]);
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }
    }
}