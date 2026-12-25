<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model\Order;

use CodeCave\EAN\Api\Data\EanDetails;
use CodeCave\EAN\Api\Data\EanOrder;
use CodeCave\EAN\Api\EanNumberInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Model\Ui\ConfigProvider;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;

/**
 * Builds EanOrder from the order and payment rows
 */
class OrderSource
{
    public const KEYS = [
        EanDetails::NUMBER => 'ean_number',
        EanDetails::INSTITUTION => 'ean_ins',
        EanDetails::REFERENCE => 'ean_ref',
        EanDetails::COMPANY => 'ean_company',
    ];

    /**
     * @param OrderResource $orderResource
     * @param Json $json
     * @param EncryptorInterface $encryptor
     * @param EanNumberInterface $eanNumber
     */
    public function __construct(
        private readonly OrderResource $orderResource,
        private readonly Json $json,
        private readonly EncryptorInterface $encryptor,
        private readonly EanNumberInterface $eanNumber
    ) {
    }

    /**
     * Connection of the order tables
     *
     * @return AdapterInterface
     */
    public function connection(): AdapterInterface
    {
        return $this->orderResource->getConnection();
    }

    /**
     * Name of a table with the shop's prefix
     *
     * @param string $name
     * @return string
     */
    public function table(string $name): string
    {
        return $this->orderResource->getTable($name);
    }

    /**
     * Order rows (o) with their payment rows (p), without columns
     *
     * @return Select
     */
    public function select(): Select
    {
        return $this->connection()->select()
            ->from(['o' => $this->orderResource->getMainTable()], [])
            ->joinLeft(['p' => $this->table('sales_order_payment')], 'p.parent_id = o.entity_id', []);
    }

    /**
     * The columns build() needs
     *
     * @return array
     */
    public function columns(): array
    {
        $invoices = $this->connection()->select()
            ->from(['i' => $this->table('sales_invoice')], [new Expression('1')])
            ->where('i.order_id = o.entity_id')
            ->where('i.state IS NULL OR i.state <> ?', Invoice::STATE_CANCELED);

        return [
            'o.entity_id', 'o.increment_id', 'o.store_id', 'o.state', 'o.status', 'o.created_at', 'o.updated_at',
            'o.base_grand_total', 'o.base_currency_code', 'p.method', 'p.additional_information',
            'invoiced' => new Expression('EXISTS (' . $invoices . ')'),
        ];
    }

    /**
     * Read one order
     *
     * @param int $orderId
     * @param bool $lock keep the order and payment rows locked until the transaction ends
     * @return EanOrder
     * @throws RefusalException
     */
    public function load(int $orderId, bool $lock = false): EanOrder
    {
        $select = $this->select()->columns($this->columns())->where('o.entity_id = ?', $orderId)->forUpdate($lock);
        $row = $this->connection()->fetchRow($select);
        if (!$row) {
            throw new RefusalException(__('No order has id %1.', $orderId));
        }

        return $this->build($row);
    }

    /**
     * Turn a row of columns() into an order
     *
     * @param array $row
     * @return EanOrder
     */
    public function build(array $row): EanOrder
    {
        $method = (string) $row['method'];
        $details = null;
        $valid = false;
        if ($method === ConfigProvider::CODE) {
            $details = $this->details((string) $row['additional_information']);
            $valid = $this->eanNumber->isValid((string) $details->number);
        }

        return new EanOrder(
            (int) $row['entity_id'],
            (string) $row['increment_id'],
            $row['store_id'] === null ? null : (int) $row['store_id'],
            (string) $row['state'],
            (string) $row['status'],
            (string) $row['created_at'],
            (string) $row['updated_at'],
            (float) $row['base_grand_total'],
            (string) $row['base_currency_code'],
            (bool) $row['invoiced'],
            $method,
            $details,
            $valid,
            $this->revision($row, $method, $details)
        );
    }

    /**
     * Read the four fields; one that was never stored reads as empty text
     *
     * @param string $additionalInformation
     * @return EanDetails
     */
    private function details(string $additionalInformation): EanDetails
    {
        try {
            $stored = $this->json->unserialize($additionalInformation === '' ? '[]' : $additionalInformation);
        } catch (\InvalidArgumentException $e) {
            $stored = [];
        }
        $values = [];
        foreach (self::KEYS as $field => $key) {
            $value = is_array($stored) ? ($stored[$key] ?? '') : '';
            $values[$field] = is_scalar($value) ? (string) $value : '';
        }

        return new EanDetails(...$values);
    }

    /**
     * Keyed, so nobody can test a guess of a masked field against it
     *
     * @param array $row
     * @param string $method
     * @param EanDetails|null $details
     * @return string
     */
    private function revision(array $row, string $method, ?EanDetails $details): string
    {
        return (string) $this->encryptor->hash($this->json->serialize([
            (int) $row['entity_id'], (string) $row['state'], (string) $row['status'], (string) $row['updated_at'],
            (bool) $row['invoiced'], $method, $details?->toArray(),
        ]));
    }
}
