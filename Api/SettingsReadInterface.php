<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api;

use CodeCave\EAN\Api\Data\EanAvailability;
use CodeCave\EAN\Api\Data\EanSettings;
use CodeCave\EAN\Exception\RefusalException;

/**
 * Reads the settings of the EAN payment method. Changes nothing.
 *
 * @api
 */
interface SettingsReadInterface
{
    /**
     * Every setting at a scope, with the scope its value comes from
     *
     * @param string $scope default, websites or stores
     * @param int $scopeId 0 for default
     * @return EanSettings
     * @throws RefusalException when the scope does not exist
     */
    public function get(string $scope, int $scopeId): EanSettings;

    /**
     * Whether checkout in a store view offers EAN to a billing country; cart rules of other modules are not asked
     *
     * @param int $storeId
     * @param string $countryId two letters, for example DK
     * @return EanAvailability
     * @throws RefusalException when the store view or the country does not exist
     */
    public function isOffered(int $storeId, string $countryId): EanAvailability;
}
