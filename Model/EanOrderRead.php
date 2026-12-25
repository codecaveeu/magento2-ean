<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model;

use CodeCave\EAN\Api\Data\EanDetails;
use CodeCave\EAN\Api\Data\EanOrder;
use CodeCave\EAN\Api\Data\EanOrderCriteria;
use CodeCave\EAN\Api\Data\EanOrderPage;
use CodeCave\EAN\Api\Data\EanReportCriteria;
use CodeCave\EAN\Api\Data\EanReportPage;
use CodeCave\EAN\Api\Data\EanReportRow;
use CodeCave\EAN\Api\EanNumberInterface;
use CodeCave\EAN\Api\EanOrderReadInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Model\Order\CriteriaFilter;
use CodeCave\EAN\Model\Order\EanColumn;
use CodeCave\EAN\Model\Order\OrderSource;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Sales\Model\Order;

class EanOrderRead implements EanOrderReadInterface
{
    /**
     * @param OrderSource $orders
     * @param CriteriaFilter $filter
     * @param EanColumn $column
     * @param EanNumberInterface $eanNumber
     */
    public function __construct(
        private readonly OrderSource $orders,
        private readonly CriteriaFilter $filter,
        private readonly EanColumn $column,
        private readonly EanNumberInterface $eanNumber
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(int $orderId): EanOrder
    {
        return $this->orders->load($orderId);
    }

    /**
     * @inheritdoc
     */
    public function search(EanOrderCriteria $criteria): EanOrderPage
    {
        $this->filter->assertPageSize($criteria->pageSize, EanOrderCriteria::MAX_PAGE_SIZE);
        $connection = $this->orders->connection();
        $select = $this->orders->select();
        $this->filter->apply(
            $select,
            $criteria->createdFrom,
            $criteria->createdTo,
            $criteria->storeIds,
            $criteria->statuses
        );
        if ($criteria->number !== null) {
            $number = $this->eanNumber->clean($criteria->number);
            $this->assertNotEmpty('number', $number);
            $select->where($this->column->cleanNumber($connection) . ' = ?', $number);
        }
        $parts = [
            EanDetails::INSTITUTION => $criteria->institution,
            EanDetails::REFERENCE => $criteria->reference,
            EanDetails::COMPANY => $criteria->company,
        ];
        foreach ($parts as $field => $part) {
            if ($part === null) {
                continue;
            }
            $part = trim($part);
            $this->assertNotEmpty($field, $part);
            $select->where(
                'LOWER(' . $this->column->text($connection, $field) . ') LIKE ?',
                '%' . addcslashes(mb_strtolower($part, 'UTF-8'), '\\%_') . '%'
            );
        }
        if ($criteria->invalidNumberOnly) {
            $number = $this->column->text($connection, EanDetails::NUMBER);
            $select->where(
                "$number IS NULL OR $number NOT REGEXP ?",
                '^[0-9]{' . EanNumberInterface::DIGITS . '}\z'
            );
        }

        $total = (int) $connection->fetchOne((clone $select)->columns([new Expression('COUNT(*)')]));
        if ($criteria->beforeOrderId !== null) {
            $select->where('o.entity_id < ?', $criteria->beforeOrderId);
        }
        $select->columns($this->orders->columns())->order('o.entity_id DESC')->limit($criteria->pageSize + 1);
        $rows = $connection->fetchAll($select);
        $more = count($rows) > $criteria->pageSize;
        $orders = array_map([$this->orders, 'build'], array_slice($rows, 0, $criteria->pageSize));

        return new EanOrderPage($orders, $total, $more ? end($orders)->orderId : null);
    }

    /**
     * @inheritdoc
     */
    public function report(EanReportCriteria $criteria): EanReportPage
    {
        $this->filter->assertPageSize($criteria->pageSize, EanReportCriteria::MAX_PAGE_SIZE);
        foreach (['groupBy' => EanReportCriteria::GROUPS, 'sort' => EanReportCriteria::SORTS] as $name => $allowed) {
            if (!in_array($criteria->$name, $allowed, true)) {
                throw new RefusalException(__('%1 must be one of %2.', $name, implode(', ', $allowed)));
            }
        }
        if ($criteria->page < 1) {
            throw new RefusalException(__('page must be 1 or more.'));
        }
        $connection = $this->orders->connection();
        $select = $this->orders->select()->joinLeft(
            ['s' => $connection->getTableName('store')],
            's.store_id = o.store_id',
            []
        );
        $this->filter->apply(
            $select,
            $criteria->createdFrom,
            $criteria->createdTo,
            $criteria->storeIds,
            $criteria->statuses
        );
        if ($criteria->statuses === []) {
            $select->where('o.state <> ?', Order::STATE_CANCELED);
        }
        [$label, $key] = $this->groupExpressions($criteria->groupBy);
        $select->columns([
            'group_label' => new Expression($label),
            'website_id' => 's.website_id',
            'currency' => 'o.base_currency_code',
            'orders' => new Expression('COUNT(*)'),
            'total' => new Expression('SUM(o.base_grand_total)'),
            'first_at' => new Expression('MIN(o.created_at)'),
            'last_at' => new Expression('MAX(o.created_at)'),
        ])->group([new Expression($key), 's.website_id', 'o.base_currency_code']);

        $total = (int) $connection->fetchOne(
            $connection->select()->from(['g' => new Expression('(' . $select . ')')], [new Expression('COUNT(*)')])
        );
        $order = $criteria->groupBy === EanReportCriteria::GROUP_MONTH ? 'group_label' : $criteria->sort;
        $select->order([$order . ' ' . Select::SQL_DESC, 'group_label', 's.website_id', 'o.base_currency_code'])
            ->limitPage($criteria->page, $criteria->pageSize);

        return new EanReportPage(array_map([$this, 'row'], $connection->fetchAll($select)), $total);
    }

    /**
     * The shown text of a group and what makes two orders the same group
     *
     * @param string $groupBy
     * @return string[]
     */
    private function groupExpressions(string $groupBy): array
    {
        $connection = $this->orders->connection();
        switch ($groupBy) {
            case EanReportCriteria::GROUP_NUMBER:
                $key = "NULLIF({$this->column->cleanNumber($connection)}, '')";

                return ["MIN($key)", $key];
            case EanReportCriteria::GROUP_INSTITUTION:
                $text = "NULLIF(TRIM({$this->column->text($connection, EanDetails::INSTITUTION)}), '')";

                return ["MIN($text)", "LOWER($text)"];
            case EanReportCriteria::GROUP_STORE:
                return ['o.store_id', 'o.store_id'];
            default:
                $month = "DATE_FORMAT(o.created_at, '%Y-%m')";

                return ["MIN($month)", $month];
        }
    }

    /**
     * Turn a result row into a report row
     *
     * @param array $row
     * @return EanReportRow
     */
    private function row(array $row): EanReportRow
    {
        return new EanReportRow(
            $row['group_label'] === null ? null : (string) $row['group_label'],
            $row['website_id'] === null ? null : (int) $row['website_id'],
            (string) $row['currency'],
            (int) $row['orders'],
            (float) $row['total'],
            (string) $row['first_at'],
            (string) $row['last_at']
        );
    }

    /**
     * Refuse a filter that is empty once cleaned
     *
     * @param string $name
     * @param string $value
     * @return void
     * @throws RefusalException
     */
    private function assertNotEmpty(string $name, string $value): void
    {
        if ($value === '') {
            throw new RefusalException(__('%1 must not be empty; leave it out to match every order.', $name));
        }
    }
}
