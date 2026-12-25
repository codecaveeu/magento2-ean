<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model\Order;

use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Model\Ui\ConfigProvider;
use Magento\Framework\DB\Select;

/**
 * The filters that search and report share
 */
class CriteriaFilter
{
    private const DATE = 'Y-m-d H:i:s';

    /**
     * Limit a select of OrderSource to EAN orders of a period, store views and statuses
     *
     * @param Select $select
     * @param string|null $from
     * @param string|null $to
     * @param int[] $storeIds
     * @param string[] $statuses
     * @return void
     * @throws RefusalException
     */
    public function apply(Select $select, ?string $from, ?string $to, array $storeIds, array $statuses): void
    {
        foreach (['createdFrom' => $from, 'createdTo' => $to] as $name => $date) {
            $parsed = $date === null ? null : \DateTimeImmutable::createFromFormat('!' . self::DATE, $date);
            if ($date !== null && (!$parsed || $parsed->format(self::DATE) !== $date)) {
                throw new RefusalException(__('%1 must be a UTC time like 2026-01-31 00:00:00.', $name));
            }
        }
        if ($from !== null && $to !== null && $from > $to) {
            throw new RefusalException(__('createdFrom must not be after createdTo.'));
        }
        $select->where('p.method = ?', ConfigProvider::CODE);
        if ($from !== null) {
            $select->where('o.created_at >= ?', $from);
        }
        if ($to !== null) {
            $select->where('o.created_at <= ?', $to);
        }
        if ($storeIds !== []) {
            $select->where('o.store_id IN (?)', array_map('intval', $storeIds));
        }
        if ($statuses !== []) {
            $select->where('o.status IN (?)', array_map('strval', $statuses));
        }
    }

    /**
     * Refuse a page size outside its bounds
     *
     * @param int $pageSize
     * @param int $max
     * @return void
     * @throws RefusalException
     */
    public function assertPageSize(int $pageSize, int $max): void
    {
        if ($pageSize < 1 || $pageSize > $max) {
            throw new RefusalException(__('pageSize must be from 1 to %1.', $max));
        }
    }
}
