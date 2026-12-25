<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model;

use CodeCave\EAN\Api\Data\EanSettings;
use CodeCave\EAN\Api\Data\EanSettingsChange;
use CodeCave\EAN\Api\SettingsManagementInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Model\Settings\CountryList;
use CodeCave\EAN\Model\Settings\SettingsSource;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

class SettingsManagement implements SettingsManagementInterface
{
    /**
     * @param SettingsSource $source
     * @param CountryList $countries
     * @param AdminUser $adminUser
     * @param ResourceConnection $resource
     * @param WriterInterface $writer
     * @param TypeListInterface $cacheTypes
     * @param ReinitableConfigInterface $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly SettingsSource $source,
        private readonly CountryList $countries,
        private readonly AdminUser $adminUser,
        private readonly ResourceConnection $resource,
        private readonly WriterInterface $writer,
        private readonly TypeListInterface $cacheTypes,
        private readonly ReinitableConfigInterface $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function preview(array $values, string $scope, int $scopeId): EanSettingsChange
    {
        $chain = $this->source->chain($scope, $scopeId);

        return $this->plan($chain, $this->source->rows($chain), $this->normalise($values, $chain));
    }

    /**
     * @inheritdoc
     */
    public function save(
        array $values,
        string $scope,
        int $scopeId,
        int $adminUserId,
        ?string $expectedRevision = null
    ): EanSettingsChange {
        $adminName = $this->adminUser->name($adminUserId);
        $chain = $this->source->chain($scope, $scopeId);
        $texts = $this->normalise($values, $chain);
        $connection = $this->resource->getConnection();
        $connection->beginTransaction();
        try {
            $change = $this->plan($chain, $this->source->rows($chain, true), $texts);
            if ($expectedRevision !== null && !hash_equals($change->before->revision, $expectedRevision)) {
                throw new RefusalException(__(
                    'The EAN settings have changed since they were read. Read them again before changing them.'
                ));
            }
            foreach ($change->changedFields as $field) {
                if ($texts[$field] === null) {
                    $this->writer->delete(SettingsSource::PATH . $field, $scope, $scopeId);
                } else {
                    $this->writer->save(SettingsSource::PATH . $field, $texts[$field], $scope, $scopeId);
                }
            }
            $stored = $this->source->resolve($chain, $this->source->rows($chain, true));
            if ($stored != $change->after) {
                throw new LocalizedException(__('The EAN settings did not read back as sent, so nothing was saved.'));
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        if ($change->changedFields === []) {
            return $change;
        }
        $this->cacheTypes->cleanType(ConfigCache::TYPE_IDENTIFIER);
        $this->config->reinit();
        $this->logger->info('EAN settings changed', [
            'admin' => $adminName, 'scope' => $scope, 'scope_id' => $scopeId, 'fields' => $change->changedFields,
        ]);

        return new EanSettingsChange($change->before, $stored, $change->changedFields);
    }

    /**
     * Apply the texts to the scope's own rows and compare
     *
     * @param array $chain
     * @param array $rows
     * @param array<string, string|null> $texts
     * @return EanSettingsChange
     * @throws RefusalException
     */
    private function plan(array $chain, array $rows, array $texts): EanSettingsChange
    {
        $before = $this->source->resolve($chain, $rows);
        $own = $chain[0][0];
        $changed = [];
        foreach ($texts as $field => $text) {
            if (($rows[$own][$field] ?? null) !== $text) {
                $changed[] = $field;
            }
            if ($text === null) {
                unset($rows[$own][$field]);
            } else {
                $rows[$own][$field] = $text;
            }
        }
        $after = $this->source->resolve($chain, $rows);
        $this->assertCountriesLeft($after, $texts);

        return new EanSettingsChange($before, $after, $changed);
    }

    /**
     * A limit without countries would take EAN away from every shopper
     *
     * @param EanSettings $after
     * @param array $texts
     * @return void
     * @throws RefusalException
     */
    private function assertCountriesLeft(EanSettings $after, array $texts): void
    {
        $touched = array_key_exists(self::ALLOW_SPECIFIC, $texts) || array_key_exists(self::SPECIFIC_COUNTRY, $texts);
        if ($touched && $after->settings[self::ALLOW_SPECIFIC]->value === true
            && $after->settings[self::SPECIFIC_COUNTRY]->value === []
        ) {
            throw new RefusalException(__(
                'allowspecific needs at least one country in specificcountry. To hide EAN from everyone set active to false.'
            ));
        }
    }

    /**
     * Check every value and turn it into the text Magento stores; null removes the scope's own value
     *
     * @param array $values
     * @param array $chain
     * @return array<string, string|null>
     * @throws RefusalException
     */
    private function normalise(array $values, array $chain): array
    {
        if ($values === []) {
            throw new RefusalException(__('Send at least one of %1.', implode(', ', self::FIELDS)));
        }
        $texts = [];
        foreach ($values as $field => $value) {
            if (!in_array($field, self::FIELDS, true)) {
                throw new RefusalException(__('Unknown setting "%1". Use %2.', $field, implode(', ', self::FIELDS)));
            }
            if ($chain[0][0] === ScopeInterface::SCOPE_STORES && !in_array($field, self::STORE_FIELDS, true)) {
                throw new RefusalException(__('%1 is set per website, not per store view.', $field));
            }
            if ($this->source->isLocked($chain, $field)) {
                throw new RefusalException(__('%1 is fixed in the shop\'s app/etc files or environment.', $field));
            }
            $texts[$field] = $value === null ? null : $this->text($field, $value);
        }

        return $texts;
    }

    /**
     * One value as stored text
     *
     * @param string $field
     * @param mixed $value
     * @return string
     * @throws RefusalException
     */
    private function text(string $field, mixed $value): string
    {
        switch ($field) {
            case self::ACTIVE:
            case self::ALLOW_SPECIFIC:
                if (!is_bool($value)) {
                    throw new RefusalException(__('%1 must be true or false.', $field));
                }

                return $value ? '1' : '0';
            case self::SORT_ORDER:
                if (!is_int($value) || $value < 0 || $value > self::MAX_SORT_ORDER) {
                    throw new RefusalException(__('%1 must be a whole number from 0 to %2.', $field, self::MAX_SORT_ORDER));
                }

                return (string) $value;
            case self::SPECIFIC_COUNTRY:
                return $this->countryText($value);
            case self::TITLE:
                $title = is_string($value) ? trim($value) : '';
                if (!$this->isText($title, self::MAX_TITLE, '\p{C}\p{Zl}\p{Zp}') || $title === '') {
                    throw new RefusalException(__('%1 must be one line of 1 to %2 characters.', $field, self::MAX_TITLE));
                }

                return $title;
            default:
                if (!is_string($value) || !$this->isText($value, self::MAX_INSTRUCTIONS, '\x00-\x08\x0B\x0C\x0E-\x1F')) {
                    throw new RefusalException(__('%1 must be a text of at most %2 characters.', $field, self::MAX_INSTRUCTIONS));
                }

                return $value;
        }
    }

    /**
     * Country ids as Magento stores them
     *
     * @param mixed $value
     * @return string
     * @throws RefusalException
     */
    private function countryText(mixed $value): string
    {
        if (!is_array($value) || array_filter($value, 'is_string') !== $value) {
            throw new RefusalException(__('specificcountry must be a list of country ids, for example DK and SE.'));
        }
        $ids = array_values(array_unique($value));
        $unknown = $this->countries->unknown($ids);
        if ($unknown !== []) {
            throw new RefusalException(__('Not in the shop\'s country list: %1.', implode(', ', $unknown)));
        }

        return implode(',', $ids);
    }

    /**
     * Whether the text is valid UTF-8, short enough and free of the given characters
     *
     * @param string $text
     * @param int $max
     * @param string $forbidden characters for a regular expression class
     * @return bool
     */
    private function isText(string $text, int $max, string $forbidden): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && mb_strlen($text, 'UTF-8') <= $max
            && preg_match('/[' . $forbidden . ']/u', $text) === 0;
    }
}
