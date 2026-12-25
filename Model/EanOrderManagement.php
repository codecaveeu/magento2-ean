<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model;

use CodeCave\EAN\Api\Data\EanDetails;
use CodeCave\EAN\Api\Data\EanOrder;
use CodeCave\EAN\Api\Data\EanOrderChange;
use CodeCave\EAN\Api\EanNumberInterface;
use CodeCave\EAN\Api\EanOrderManagementInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Model\Order\OrderSource;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderPaymentInterfaceFactory;
use Magento\Sales\Api\Data\OrderStatusHistoryInterfaceFactory;
use Magento\Sales\Api\OrderPaymentRepositoryInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Payment as PaymentResource;

class EanOrderManagement implements EanOrderManagementInterface
{
    private const MAX_REASON = 255;

    /**
     * Shorter values turn up in ordinary words, so a reason may hold them
     */
    private const MIN_GUARDED = 3;

    /**
     * @param OrderSource $orders
     * @param EanNumberInterface $eanNumber
     * @param AdminUser $adminUser
     * @param OrderPaymentInterfaceFactory $paymentFactory
     * @param PaymentResource $paymentResource
     * @param OrderPaymentRepositoryInterface $paymentRepository
     * @param OrderStatusHistoryInterfaceFactory $historyFactory
     * @param OrderStatusHistoryRepositoryInterface $historyRepository
     */
    public function __construct(
        private readonly OrderSource $orders,
        private readonly EanNumberInterface $eanNumber,
        private readonly AdminUser $adminUser,
        private readonly OrderPaymentInterfaceFactory $paymentFactory,
        private readonly PaymentResource $paymentResource,
        private readonly OrderPaymentRepositoryInterface $paymentRepository,
        private readonly OrderStatusHistoryInterfaceFactory $historyFactory,
        private readonly OrderStatusHistoryRepositoryInterface $historyRepository
    ) {
    }

    /**
     * @inheritdoc
     */
    public function preview(int $orderId, EanDetails $details): EanOrderChange
    {
        return $this->plan($this->orders->load($orderId), $this->normalise($details));
    }

    /**
     * @inheritdoc
     */
    public function update(
        int $orderId,
        EanDetails $details,
        int $adminUserId,
        string $reason,
        ?string $expectedRevision = null
    ): EanOrderChange {
        $adminName = $this->adminUser->name($adminUserId);
        $details = $this->normalise($details);
        $reason = $this->readReason($reason);
        $connection = $this->orders->connection();
        $connection->beginTransaction();
        try {
            $before = $this->orders->load($orderId, true);
            if ($expectedRevision !== null && !hash_equals($before->revision, $expectedRevision)) {
                throw new RefusalException(__(
                    'Order %1 has changed since it was read. Read it again before changing it.',
                    $before->incrementId
                ));
            }
            $change = $this->plan($before, $details);
            $this->assertReasonHoldsNoValue($reason, $change);
            if ($change->changedFields !== []) {
                $this->savePayment($change);
                $this->addComment($change, $adminName, $reason);
                $change = $this->readBack($change);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $change;
    }

    /**
     * Add the stored order to the change, or stop before the transaction ends
     *
     * @param EanOrderChange $change
     * @return EanOrderChange
     * @throws LocalizedException
     */
    private function readBack(EanOrderChange $change): EanOrderChange
    {
        $stored = $this->orders->load($change->before->orderId, true);
        if ($stored->details?->toArray() !== $change->after->toArray()) {
            throw new LocalizedException(__(
                'The EAN details of order %1 did not read back as sent, so nothing was saved.',
                $change->before->incrementId
            ));
        }

        return new EanOrderChange($change->before, $change->after, $change->changedFields, $stored);
    }

    /**
     * Work out the new details, or refuse the order
     *
     * @param EanOrder $order
     * @param EanDetails $details
     * @return EanOrderChange
     * @throws RefusalException
     */
    private function plan(EanOrder $order, EanDetails $details): EanOrderChange
    {
        if ($order->details === null) {
            throw new RefusalException(__(
                'Order %1 was not paid with EAN (payment method "%2").',
                $order->incrementId,
                $order->paymentMethod
            ));
        }
        if (in_array($order->state, [Order::STATE_CANCELED, Order::STATE_CLOSED], true)) {
            throw new RefusalException(__(
                'Order %1 is %2, so its EAN details can no longer be changed.',
                $order->incrementId,
                $order->state
            ));
        }
        $sent = array_filter($details->toArray(), static fn (?string $value): bool => $value !== null);
        $stored = $order->details->toArray();
        $changed = array_keys(array_diff_assoc($sent, $stored));

        return new EanOrderChange($order, new EanDetails(...array_merge($stored, $sent)), $changed, null);
    }

    /**
     * Clean the sent fields as checkout does and refuse what an order must not hold
     *
     * @param EanDetails $details
     * @return EanDetails
     * @throws RefusalException
     */
    private function normalise(EanDetails $details): EanDetails
    {
        $values = $details->toArray();
        if (array_filter($values, static fn (?string $value): bool => $value !== null) === []) {
            throw new RefusalException(__('Send at least one of %1.', implode(', ', array_keys($values))));
        }
        foreach ($values as $field => $value) {
            if ($value === null) {
                continue;
            }
            if ($field === EanDetails::NUMBER) {
                $values[$field] = $this->eanNumber->clean($value);
                if (!$this->eanNumber->isValid($values[$field])) {
                    throw new RefusalException(__('The EAN number must be exactly 13 digits.'));
                }
                continue;
            }
            $values[$field] = trim($value);
            if (!$this->isLine($values[$field], self::MAX_LENGTH)) {
                throw new RefusalException(__('%1 must be one line of at most %2 characters.', $field, self::MAX_LENGTH));
            }
        }

        return new EanDetails(...$values);
    }

    /**
     * Read the reason as one line of text
     *
     * @param string $reason
     * @return string
     * @throws RefusalException
     */
    private function readReason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || !$this->isLine($reason, self::MAX_REASON)) {
            throw new RefusalException(__('The reason must be one line of 1 to %1 characters.', self::MAX_REASON));
        }

        return $reason;
    }

    /**
     * Whether the text is one line of valid UTF-8 within a length
     *
     * @param string $text
     * @param int $max
     * @return bool
     */
    private function isLine(string $text, int $max): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && mb_strlen($text, 'UTF-8') <= $max
            && preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $text) === 0;
    }

    /**
     * The order comment holds the reason and must not hold EAN details
     *
     * @param string $reason
     * @param EanOrderChange $change
     * @return void
     * @throws RefusalException
     */
    private function assertReasonHoldsNoValue(string $reason, EanOrderChange $change): void
    {
        $texts = [mb_strtolower($reason, 'UTF-8'), $this->eanNumber->clean($reason)];
        $before = $change->before->details->toArray();
        $after = $change->after->toArray();
        foreach ($change->changedFields as $field) {
            foreach ([$before[$field], $after[$field]] as $value) {
                $value = mb_strtolower(trim((string) $value), 'UTF-8');
                if (mb_strlen($value, 'UTF-8') < self::MIN_GUARDED) {
                    continue;
                }
                foreach ($texts as $text) {
                    if (str_contains($text, $value)) {
                        throw new RefusalException(__(
                            'The reason goes into the order comment, so it must not repeat an EAN detail.'
                        ));
                    }
                }
            }
        }
    }

    /**
     * Store the changed fields on the order's payment
     *
     * @param EanOrderChange $change
     * @return void
     */
    private function savePayment(EanOrderChange $change): void
    {
        $payment = $this->paymentFactory->create();
        $this->paymentResource->load($payment, $change->before->orderId, 'parent_id');
        $values = $change->after->toArray();
        foreach ($change->changedFields as $field) {
            $payment->setAdditionalInformation(OrderSource::KEYS[$field], $values[$field]);
        }
        $this->paymentRepository->save($payment);
    }

    /**
     * Add the internal order comment
     *
     * @param EanOrderChange $change
     * @param string $adminName
     * @param string $reason
     * @return void
     */
    private function addComment(EanOrderChange $change, string $adminName, string $reason): void
    {
        $labels = [
            EanDetails::NUMBER => __('EAN number'),
            EanDetails::INSTITUTION => __('institution'),
            EanDetails::REFERENCE => __('reference'),
            EanDetails::COMPANY => __('company'),
        ];
        $changed = array_map(static fn (string $field): string => (string) $labels[$field], $change->changedFields);
        $comment = $this->historyFactory->create();
        $comment->setParentId($change->before->orderId);
        $comment->setEntityName(Order::ENTITY);
        $comment->setStatus($change->before->status);
        $comment->setIsCustomerNotified(0);
        $comment->setIsVisibleOnFront(0);
        $comment->setComment((string) __(
            'EAN details changed by admin user %1: %2. Reason: %3',
            $adminName,
            implode(', ', $changed),
            $reason
        ));
        $this->historyRepository->save($comment);
    }
}
