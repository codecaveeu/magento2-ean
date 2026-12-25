<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model\Settings;

use CodeCave\EAN\Api\Data\EanSetting;
use CodeCave\EAN\Api\Data\EanSettings;
use CodeCave\EAN\Api\SettingsManagementInterface as Fields;
use CodeCave\EAN\Exception\RefusalException;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Reads the stored rows of the EAN settings and works out what applies at a scope
 */
class SettingsSource
{
    public const PATH = 'payment/ean/';

    /**
     * @param ResourceConnection $resource
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param Initial $shipped
     * @param SettingChecker $settingChecker
     * @param EncryptorInterface $encryptor
     * @param Json $json
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Initial $shipped,
        private readonly SettingChecker $settingChecker,
        private readonly EncryptorInterface $encryptor,
        private readonly Json $json
    ) {
    }

    /**
     * The scope and the ones it inherits from, nearest first, each as [scope, id, code]
     *
     * @param string $scope
     * @param int $scopeId
     * @return array<int, array{string, int, string|null}>
     * @throws RefusalException
     */
    public function chain(string $scope, int $scopeId): array
    {
        $default = [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0, null];
        try {
            if ($scope === $default[0] && $scopeId === 0) {
                return [$default];
            }
            if ($scope === ScopeInterface::SCOPE_WEBSITES && $scopeId > 0) {
                return [[$scope, $scopeId, $this->storeManager->getWebsite($scopeId)->getCode()], $default];
            }
            if ($scope === ScopeInterface::SCOPE_STORES && $scopeId > 0) {
                $store = $this->storeManager->getStore($scopeId);
                $websiteId = (int) $store->getWebsiteId();
                $website = $this->storeManager->getWebsite($websiteId);

                return [
                    [$scope, $scopeId, $store->getCode()],
                    [ScopeInterface::SCOPE_WEBSITES, $websiteId, $website->getCode()],
                    $default,
                ];
            }
        } catch (LocalizedException $e) {
            throw new RefusalException(__('No scope "%1" has id %2.', $scope, $scopeId), $e);
        }

        throw new RefusalException(__('No scope "%1" has id %2.', $scope, $scopeId));
    }

    /**
     * Stored rows of the chain as [scope => [field => value]]
     *
     * @param array $chain
     * @param bool $lock keep the rows locked until the transaction ends
     * @return array<string, array<string, string>>
     */
    public function rows(array $chain, bool $lock = false): array
    {
        $connection = $this->resource->getConnection();
        $scopes = [];
        foreach ($chain as [$scope, $id]) {
            $scopes[] = $connection->quoteInto('(scope = ?', $scope) . $connection->quoteInto(' AND scope_id = ?)', $id);
        }
        $paths = array_map(static fn (string $field): string => self::PATH . $field, Fields::FIELDS);
        $select = $connection->select()
            ->from($this->resource->getTableName('core_config_data'), ['scope', 'path', 'value'])
            ->where('path IN (?)', $paths)
            ->where(implode(' OR ', $scopes))
            ->forUpdate($lock);
        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $rows[$row['scope']][substr($row['path'], strlen(self::PATH))] = (string) $row['value'];
        }

        return $rows;
    }

    /**
     * What applies at the first scope of a chain, given these rows
     *
     * @param array $chain
     * @param array $rows
     * @return EanSettings
     */
    public function resolve(array $chain, array $rows): EanSettings
    {
        [$ownScope, $ownId] = $chain[0];
        $shipped = $this->shipped->getData(ScopeConfigInterface::SCOPE_TYPE_DEFAULT)['payment']['ean'] ?? [];
        $settings = [];
        foreach (Fields::FIELDS as $field) {
            $source = EanSetting::SOURCE_SHIPPED;
            $value = (string) ($shipped[$field] ?? '');
            if ($this->isLocked($chain, $field)) {
                $source = EanSetting::SOURCE_FILE;
                $value = (string) $this->scopeConfig->getValue(self::PATH . $field, $ownScope, $chain[0][2]);
            } else {
                foreach ($chain as [$scope]) {
                    if (isset($rows[$scope][$field])) {
                        $source = $scope;
                        $value = $rows[$scope][$field];
                        break;
                    }
                }
            }
            $settings[$field] = new EanSetting(
                $this->typed($field, $value),
                $source,
                !isset($rows[$ownScope][$field])
            );
        }

        return new EanSettings($ownScope, $ownId, $settings, $this->revision($chain, $settings));
    }

    /**
     * Whether app/etc or the environment fixes the setting, so a stored value would not apply
     *
     * @param array $chain
     * @param string $field
     * @return bool
     */
    public function isLocked(array $chain, string $field): bool
    {
        foreach ($chain as [$scope, , $code]) {
            if ($this->settingChecker->isReadOnly(self::PATH . $field, $scope, $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A stored text as the type callers use
     *
     * @param string $field
     * @param string $value
     * @return bool|int|string|string[]|null
     */
    private function typed(string $field, string $value): bool|int|string|array|null
    {
        return match ($field) {
            Fields::ACTIVE, Fields::ALLOW_SPECIFIC => (bool) (int) $value,
            Fields::SPECIFIC_COUNTRY => array_values(array_filter(explode(',', $value))),
            Fields::SORT_ORDER => $value === '' ? null : (int) $value,
            default => $value,
        };
    }

    /**
     * Fingerprint of what applies at the scope and where it comes from
     *
     * @param array $chain
     * @param EanSetting[] $settings
     * @return string
     */
    private function revision(array $chain, array $settings): string
    {
        $parts = [$chain[0][0], $chain[0][1]];
        foreach ($settings as $field => $setting) {
            $parts[] = [$field, $setting->value, $setting->source];
        }

        return (string) $this->encryptor->hash($this->json->serialize($parts));
    }
}
