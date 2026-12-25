<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * What EanOrderReadInterface::report() counts. Canceled orders count only when $statuses names their status.
 *
 * @api
 */
class EanReportCriteria
{
    public const GROUP_NUMBER = 'number';
    public const GROUP_INSTITUTION = 'institution';
    public const GROUP_STORE = 'store';
    public const GROUP_MONTH = 'month';
    public const GROUPS = [self::GROUP_NUMBER, self::GROUP_INSTITUTION, self::GROUP_STORE, self::GROUP_MONTH];

    public const SORT_TOTAL = 'total';
    public const SORT_ORDERS = 'orders';
    public const SORTS = [self::SORT_TOTAL, self::SORT_ORDERS];

    public const MAX_PAGE_SIZE = 100;

    /**
     * @param string $groupBy one of GROUPS
     * @param string|null $createdFrom inclusive, UTC, Y-m-d H:i:s
     * @param string|null $createdTo inclusive, UTC, Y-m-d H:i:s
     * @param int[] $storeIds
     * @param string[] $statuses
     * @param string $sort one of SORTS, highest first; months are always newest first
     * @param int $pageSize 1 to 100
     * @param int $page from 1
     */
    public function __construct(
        public readonly string $groupBy,
        public readonly ?string $createdFrom = null,
        public readonly ?string $createdTo = null,
        public readonly array $storeIds = [],
        public readonly array $statuses = [],
        public readonly string $sort = self::SORT_TOTAL,
        public readonly int $pageSize = 20,
        public readonly int $page = 1
    ) {
    }
}
