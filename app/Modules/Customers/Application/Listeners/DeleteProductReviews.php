<?php

declare(strict_types=1);

namespace App\Modules\Customers\Application\Listeners;

use App\Modules\Customers\Infrastructure\Models\Review;
use App\Modules\Shared\Events\ProductDeleted;

final class DeleteProductReviews
{
    public function handle(ProductDeleted $event): void
    {
        Review::query()->where('product_id', $event->productId)->delete();
    }
}
