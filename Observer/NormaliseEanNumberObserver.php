<?php
declare(strict_types=1);

namespace CodeCave\EAN\Observer;

use CodeCave\EAN\Api\EanNumberInterface;
use CodeCave\EAN\Gateway\Validator\EanValidator;
use CodeCave\EAN\Model\Ui\ConfigProvider;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order\Payment;

class NormaliseEanNumberObserver implements ObserverInterface
{
    /**
     * @param EanNumberInterface $eanNumber
     */
    public function __construct(private readonly EanNumberInterface $eanNumber)
    {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $payment = $observer->getEvent()->getData('payment');
        if (!$payment instanceof Payment || $payment->getMethod() !== ConfigProvider::CODE) {
            return;
        }

        $eanNumber = $payment->getAdditionalInformation(EanValidator::FIELD);
        if (!is_string($eanNumber)) {
            return;
        }

        $normalised = $this->eanNumber->clean($eanNumber);
        if ($normalised !== $eanNumber) {
            $payment->setAdditionalInformation(EanValidator::FIELD, $normalised);
        }
    }
}
