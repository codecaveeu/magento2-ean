<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model;

use CodeCave\EAN\Api\Data\EanAvailability;
use CodeCave\EAN\Api\Data\EanSettings;
use CodeCave\EAN\Api\SettingsManagementInterface as Fields;
use CodeCave\EAN\Api\SettingsReadInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Model\Settings\CountryList;
use CodeCave\EAN\Model\Settings\SettingsSource;
use CodeCave\EAN\Model\Ui\ConfigProvider;
use Magento\Payment\Api\PaymentMethodListInterface;
use Magento\Store\Model\ScopeInterface;

class SettingsRead implements SettingsReadInterface
{
    /**
     * @param SettingsSource $source
     * @param CountryList $countries
     * @param PaymentMethodListInterface $paymentMethods
     */
    public function __construct(
        private readonly SettingsSource $source,
        private readonly CountryList $countries,
        private readonly PaymentMethodListInterface $paymentMethods
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(string $scope, int $scopeId): EanSettings
    {
        $chain = $this->source->chain($scope, $scopeId);

        return $this->source->resolve($chain, $this->source->rows($chain));
    }

    /**
     * @inheritdoc
     */
    public function isOffered(int $storeId, string $countryId): EanAvailability
    {
        $settings = $this->get(ScopeInterface::SCOPE_STORES, $storeId)->settings;
        if ($this->countries->unknown([$countryId]) !== []) {
            throw new RefusalException(__('"%1" is not a country id, for example DK.', $countryId));
        }
        $active = false;
        foreach ($this->paymentMethods->getActiveList($storeId) as $method) {
            $active = $active || $method->getCode() === ConfigProvider::CODE;
        }
        $allowed = $settings[Fields::ALLOW_SPECIFIC]->value !== true
            || in_array($countryId, $settings[Fields::SPECIFIC_COUNTRY]->value, true);

        return new EanAvailability($active && $allowed, $active, $allowed);
    }
}
