<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api;

use CodeCave\EAN\Api\Data\EanSettingsChange;
use CodeCave\EAN\Exception\RefusalException;

/**
 * Changes the settings of the EAN payment method. Checkout follows at once.
 *
 * Values by field: active and allowspecific take true or false, title and instructions a text, specificcountry a list
 * of two letter country ids, sort_order a whole number. null removes the scope's own value, so it inherits again.
 *
 * @api
 */
interface SettingsManagementInterface
{
    public const ACTIVE = 'active';
    public const TITLE = 'title';
    public const ALLOW_SPECIFIC = 'allowspecific';
    public const SPECIFIC_COUNTRY = 'specificcountry';
    public const INSTRUCTIONS = 'instructions';
    public const SORT_ORDER = 'sort_order';

    public const FIELDS = [
        self::ACTIVE, self::TITLE, self::ALLOW_SPECIFIC, self::SPECIFIC_COUNTRY, self::INSTRUCTIONS, self::SORT_ORDER,
    ];

    /**
     * Fields a single store view can have of its own; the others stop at the website
     */
    public const STORE_FIELDS = [self::TITLE, self::INSTRUCTIONS];

    public const MAX_TITLE = 255;
    public const MAX_INSTRUCTIONS = 5000;
    public const MAX_SORT_ORDER = 99999;

    /**
     * What save() would change, without writing
     *
     * @param array<string, bool|int|string|string[]|null> $values
     * @param string $scope default, websites or stores
     * @param int $scopeId 0 for default
     * @return EanSettingsChange
     * @throws RefusalException
     */
    public function preview(array $values, string $scope, int $scopeId): EanSettingsChange;

    /**
     * Save all values or none
     *
     * @param array<string, bool|int|string|string[]|null> $values
     * @param string $scope default, websites or stores
     * @param int $scopeId 0 for default
     * @param int $adminUserId an active admin user
     * @param string|null $expectedRevision EanSettings::$revision as read before; refused when changed since
     * @return EanSettingsChange
     * @throws RefusalException
     */
    public function save(
        array $values,
        string $scope,
        int $scopeId,
        int $adminUserId,
        ?string $expectedRevision = null
    ): EanSettingsChange;
}
