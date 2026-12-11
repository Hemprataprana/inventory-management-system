<?php

namespace App\Services;

use App\Models\DamageReport;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StoreOperationService
{
    private const REASONS = [
        'sold'  => 'Sold',
        'used'  => 'Used internally',
        'other' => 'Other',
    ];
    public function __construct(private StockService $stock)
    {
    }

    /** Items sold or used: store stock goes down */
    public function stockOut(User $user, int $productId, int $quantity, string $reason, ?string $note): StockMovement
    {
        $text = self::REASONS[$reason] . ($note ? ': ' . $note : '');
        return $this->stock->removeFromStore($user->store_id, $productId, $quantity, 'sale', $user->id, ['note' => $text]);
    }

    /** Damaged or expired items: the report and the stock change succeed or fail together */
    public function reportDamage(User $user, int $productId, int $quantity, string $type, ?string $note): DamageReport
    {
        return DB::transaction(function () use ($user, $productId, $quantity, $type, $note) {
            $report = DamageReport::create([
                'store_id'    => $user->store_id,
                'product_id'  => $productId,
                'quantity'    => $quantity,
                'type'        => $type,
                'note'        => $note,
                'reported_by' => $user->id,
            ]);
            $this->stock->removeFromStore(
                $user->store_id,
                $productId,
                $quantity,
                'damage',
                $user->id,
                ['note' => ucfirst($type) . ($note ? ': ' . $note : '')],
                $report
            );
            return $report->load('product:id,name,sku,unit');
        });
    }
}