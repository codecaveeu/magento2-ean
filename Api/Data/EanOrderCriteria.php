<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * What EanOrderReadInterface::search() looks for. Every filter left out matches all; all given filters must match.
 *
 * @api
 */
class EanOrderCriteria
{
    public const MAX_PAGE_SIZE = 100;

    /**
     * @param string|null $createdFrom inclusive, UTC, Y-m-d H:i:s
     * @param string|null $createdTo inclusive, UTC, Y-m-d H:i:s
     * @param int[] $storeIds
     * @param string[] $statuses
     * @param string|null $number whole number, white space and dashes ignored on both sides
     * @param string|null $institution part of the text, letter case ignored
     * @param string|null $reference part of the text, letter case ignored
     * @param string|null $company part of the text, letter case ignored
     * @param bool $invalidNumberOnly only orders whose stored number is empty or not 13 digits
     * @param int $pageSize 1 to 100
     * @param int|null $beforeOrderId the nextBeforeOrderId of the previous page
     */
    public function __construct(
        public readonly ?string $createdFrom = null,
        public readonly ?string $createdTo = null,
        public readonly array $storeIds = [],
        public readonly array $statuses = [],
        public readonly ?string $number = null,
        public readonly ?string $institution = null,
        public readonly ?string $reference = null,
        public readonly ?string $company = null,
        public readonly bool $invalidNumberOnly = false,
        public readonly int $pageSize = 20,
        public readonly ?int $beforeOrderId = null
    ) {
    }
}
