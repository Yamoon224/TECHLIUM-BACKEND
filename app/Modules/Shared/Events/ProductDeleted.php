<?php

declare(strict_types=1);

namespace App\Modules\Shared\Events;

/**
 * Published by Catalog when a product is deleted for good. Customers drops its reviews and
 * Inventory its stock movements. Orders keep their own copy of what was sold.
 */
final readonly class ProductDeleted implements DomainEvent
{
    /**
     * @param  list<int>  $offerIds
     */
    public function __construct(
        public int $productId,
        public array $offerIds,
    ) {}
}
