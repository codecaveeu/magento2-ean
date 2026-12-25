<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * One page of EAN orders, newest first
 *
 * @api
 */
class EanOrderPage
{
    /**
     * @param EanOrder[] $orders
     * @param int $totalCount orders that match on all pages
     * @param int|null $nextBeforeOrderId null on the last page
     */
    public function __construct(
        public readonly array $orders,
        public readonly int $totalCount,
        public readonly ?int $nextBeforeOrderId
    ) {
    }
}
