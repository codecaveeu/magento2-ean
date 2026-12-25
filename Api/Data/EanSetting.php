<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * One setting as it applies at the scope that was read
 *
 * @api
 */
class EanSetting
{
    public const SOURCE_FILE = 'file';
    public const SOURCE_STORES = 'stores';
    public const SOURCE_WEBSITES = 'websites';
    public const SOURCE_DEFAULT = 'default';
    public const SOURCE_SHIPPED = 'shipped';

    /**
     * @param bool|int|string|string[]|null $value typed as SettingsManagementInterface takes it
     * @param string $source where the value comes from, one of the SOURCE constants
     * @param bool $inherited whether the scope that was read has no value of its own
     */
    public function __construct(
        public readonly bool|int|string|array|null $value,
        public readonly string $source,
        public readonly bool $inherited
    ) {
    }
}
