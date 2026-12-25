<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * The settings of the EAN payment method at one scope
 *
 * @api
 */
class EanSettings
{
    /**
     * @param string $scope default, websites or stores
     * @param int $scopeId
     * @param array<string, EanSetting> $settings by the field names of SettingsManagementInterface
     * @param string $revision changes whenever one of these settings changes here or in a scope above
     */
    public function __construct(
        public readonly string $scope,
        public readonly int $scopeId,
        public readonly array $settings,
        public readonly string $revision
    ) {
    }
}
