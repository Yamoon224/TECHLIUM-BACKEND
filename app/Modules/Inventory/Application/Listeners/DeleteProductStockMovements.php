<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Listeners;

use App\Modules\Inventory\Infrastructure\Models\StockMovement;
use App\Modules\Shared\Events\ProductDeleted;

final class DeleteProductStockMovements
{
    public function handle(ProductDeleted $event): void
    {
        StockMovement::query()->whereIn('offer_id', $event->offerIds)->delete();
    }
}
