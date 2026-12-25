<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model\Order;

use Magento\Framework\DB\Adapter\AdapterInterface;

/**
 * SQL for the EAN fields inside sales_order_payment.additional_information
 */
class EanColumn
{
    /**
     * The stored text of a field; NULL when it is missing or the column holds no JSON
     *
     * @param AdapterInterface $connection
     * @param string $field a key of OrderSource::KEYS
     * @return string
     */
    public function text(AdapterInterface $connection, string $field): string
    {
        $path = $connection->quote('$.' . OrderSource::KEYS[$field]);
        $column = 'p.additional_information';

        return "IF(JSON_VALID($column), NULLIF(JSON_UNQUOTE(JSON_EXTRACT($column, $path)), 'null'), NULL)";
    }

    /**
     * The stored number without white space and dashes, as EanNumberInterface::clean() makes it
     *
     * @param AdapterInterface $connection
     * @return string
     */
    public function cleanNumber(AdapterInterface $connection): string
    {
        return 'REGEXP_REPLACE(' . $this->text($connection, 'number') . ', '
            . $connection->quote('[\s\p{Z}\p{Pd}]+') . ", '')";
    }
}
