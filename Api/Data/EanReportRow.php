<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * One group of EAN orders on one website in one base currency
 *
 * @api
 */
class EanReportRow
{
    /**
     * @param string|null $group the number, institution, store view id or month (Y-m, UTC); null when it was empty
     * @param int|null $websiteId null when the store view was deleted
     * @param string $baseCurrencyCode
     * @param int $orders
     * @param float $baseGrandTotal
     * @param string $firstOrderAt UTC
     * @param string $lastOrderAt UTC
     */
    public function __construct(
        public readonly ?string $group,
        public readonly ?int $websiteId,
        public readonly string $baseCurrencyCode,
        public readonly int $orders,
        public readonly float $baseGrandTotal,
        public readonly string $firstOrderAt,
        public readonly string $lastOrderAt
    ) {
    }
}
