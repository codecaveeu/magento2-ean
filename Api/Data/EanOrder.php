<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * An order as the EAN services see it
 *
 * @api
 */
class EanOrder
{
    /**
     * @param int $orderId
     * @param string $incrementId
     * @param int|null $storeId null when the store view was deleted
     * @param string $state
     * @param string $status
     * @param string $createdAt UTC
     * @param string $updatedAt UTC
     * @param float $baseGrandTotal
     * @param string $baseCurrencyCode
     * @param bool $invoiced whether the order has an invoice that is not canceled
     * @param string $paymentMethod
     * @param EanDetails|null $details null when the order was not paid with EAN
     * @param bool $numberValid whether the stored number is exactly 13 digits
     * @param string $revision changes whenever the order or its EAN fields change
     */
    public function __construct(
        public readonly int $orderId,
        public readonly string $incrementId,
        public readonly ?int $storeId,
        public readonly string $state,
        public readonly string $status,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly float $baseGrandTotal,
        public readonly string $baseCurrencyCode,
        public readonly bool $invoiced,
        public readonly string $paymentMethod,
        public readonly ?EanDetails $details,
        public readonly bool $numberValid,
        public readonly string $revision
    ) {
    }
}
