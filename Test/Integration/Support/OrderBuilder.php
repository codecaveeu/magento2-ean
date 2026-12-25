<?php
declare(strict_types=1);

namespace CodeCave\EAN\Test\Integration\Support;

use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Sales\Api\InvoiceOrderInterface;
use Magento\TestFramework\Helper\Bootstrap;

/**
 * Orders placed through the cart, then given the stored payment data and dates a test needs
 */
class OrderBuilder
{
    public const NUMBER = '5798000012345';

    public static function place(string $method = 'ean', array $fields = []): int
    {
        $om = Bootstrap::getObjectManager();
        $cartId = CartBuilder::guestCart('DK');
        $quote = CartBuilder::load($cartId);
        $quote->getPayment()->setMethod($method);
        foreach ($fields + ['ean_number' => self::NUMBER] as $key => $value) {
            $quote->getPayment()->setAdditionalInformation($key, $value);
        }
        $om->get(CartRepositoryInterface::class)->save($quote);

        return (int) $om->get(CartManagementInterface::class)->placeOrder($cartId);
    }

    public static function invoice(int $orderId): void
    {
        Bootstrap::getObjectManager()->create(InvoiceOrderInterface::class)->execute($orderId);
    }

    public static function setOrder(int $orderId, array $columns): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $resource->getConnection()->update(
            $resource->getTableName('sales_order'),
            $columns,
            ['entity_id = ?' => $orderId]
        );
    }

    public static function setStoredInformation(int $orderId, ?string $raw): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $resource->getConnection()->update(
            $resource->getTableName('sales_order_payment'),
            ['additional_information' => $raw],
            ['parent_id = ?' => $orderId]
        );
    }

    public static function storedInformation(int $orderId): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getTableName('sales_order_payment'), 'additional_information')
            ->where('parent_id = ?', $orderId);

        return json_decode((string) $connection->fetchOne($select), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function comments(int $orderId): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return $connection->fetchAll(
            $connection->select()->from($resource->getTableName('sales_order_status_history'))
                ->where('parent_id = ?', $orderId)->order('entity_id')
        );
    }

    public static function adminId(): int
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return (int) $connection->fetchOne(
            $connection->select()->from($resource->getTableName('admin_user'), 'user_id')
                ->where('username = ?', \Magento\TestFramework\Bootstrap::ADMIN_NAME)
        );
    }
}
