<?php
declare(strict_types=1);

namespace CodeCave\EAN\Test\Integration;

use CodeCave\EAN\Api\SettingsManagementInterface;
use CodeCave\EAN\Api\SettingsReadInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Test\Integration\Support\OrderBuilder;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase
{
    private SettingsReadInterface $read;

    private SettingsManagementInterface $management;

    protected function setUp(): void
    {
        $om = Bootstrap::getObjectManager();
        $this->read = $om->get(SettingsReadInterface::class);
        $this->management = $om->get(SettingsManagementInterface::class);
    }

    protected function tearDown(): void
    {
        Bootstrap::getObjectManager()->get(ReinitableConfigInterface::class)->reinit();
    }

    #[DbIsolation(true)]
    public function testEachScopeTellsWhereItsValueComesFrom(): void
    {
        $shipped = $this->read->get('default', 0)->settings;
        $this->assertSame([true, 'shipped', true], $this->facts($shipped['active']));
        $this->assertSame(['EAN', 'shipped', true], $this->facts($shipped['title']));
        $this->assertSame([[], 'shipped', true], $this->facts($shipped['specificcountry']));
        $this->assertSame([null, 'shipped', true], $this->facts($shipped['sort_order']));

        $this->save(['title' => 'Default title', 'sort_order' => 7], 'default', 0);
        $this->save(['title' => 'Website title', 'active' => false], 'websites', 1);
        $this->save(['title' => 'Store title'], 'stores', 1);

        $store = $this->read->get('stores', 1)->settings;
        $this->assertSame(['Store title', 'stores', false], $this->facts($store['title']));
        $this->assertSame([false, 'websites', true], $this->facts($store['active']));
        $this->assertSame([7, 'default', true], $this->facts($store['sort_order']));
        $website = $this->read->get('websites', 1)->settings;
        $this->assertSame(['Website title', 'websites', false], $this->facts($website['title']));
        $this->assertSame(['Default title', 'default', false], $this->facts($this->read->get('default', 0)->settings['title']));
    }

    #[DbIsolation(true)]
    public function testSaveReachesCheckoutConfigurationAtOnceAndNullInheritsAgain(): void
    {
        $config = Bootstrap::getObjectManager()->get(ScopeConfigInterface::class);

        $change = $this->save(['title' => 'Faktura (EAN)', 'instructions' => "Linje 1\nLinje 2"], 'stores', 1);
        $this->assertSame(['title', 'instructions'], $change->changedFields);
        $this->assertSame('Faktura (EAN)', $config->getValue('payment/ean/title', 'stores', 1));
        $this->assertSame("Linje 1\nLinje 2", $config->getValue('payment/ean/instructions', 'stores', 1));

        $change = $this->save(['title' => null], 'stores', 1);
        $this->assertSame(['EAN', 'shipped', true], $this->facts($change->after->settings['title']));
        $this->assertSame('EAN', $config->getValue('payment/ean/title', 'stores', 1));
        $this->assertSame([], $this->save(['title' => null], 'stores', 1)->changedFields);
    }

    #[DbIsolation(true)]
    public function testPreviewSaysWhatSaveDoesAndWritesNothing(): void
    {
        $values = ['active' => false, 'allowspecific' => true, 'specificcountry' => ['DK', 'SE', 'DK'], 'sort_order' => 3];
        $rows = $this->rows();

        $preview = $this->management->preview($values, 'websites', 1);
        $this->assertSame($rows, $this->rows());

        $saved = $this->save($values, 'websites', 1);
        $this->assertEquals($preview, $saved);
        $this->assertSame(['DK', 'SE'], $saved->after->settings['specificcountry']->value);
    }

    #[DbIsolation(false)]
    public function testSettingsThatDoNotReadBackAreNotAnsweredAsSaved(): void
    {
        $rows = $this->rows();
        $management = Bootstrap::getObjectManager()->create(
            SettingsManagementInterface::class,
            ['writer' => $this->createStub(WriterInterface::class)]
        );

        try {
            $management->save(['title' => 'Lost'], 'websites', 1, OrderBuilder::adminId());
            $this->fail('A lost write was answered as saved.');
        } catch (LocalizedException $e) {
            $this->assertStringContainsString('nothing was saved', $e->getMessage());
        }
        $this->assertSame($rows, $this->rows());
    }

    #[DbIsolation(true)]
    public function testAvailabilityFollowsSwitchAndCountries(): void
    {
        $this->save(['allowspecific' => true, 'specificcountry' => ['DK']], 'websites', 1);
        $this->assertTrue($this->read->isOffered(1, 'DK')->offered);
        $sweden = $this->read->isOffered(1, 'SE');
        $this->assertSame([false, true, false], [$sweden->offered, $sweden->active, $sweden->countryAllowed]);

        $this->save(['active' => false, 'allowspecific' => false], 'websites', 1);
        $sweden = $this->read->isOffered(1, 'SE');
        $this->assertSame([false, false, true], [$sweden->offered, $sweden->active, $sweden->countryAllowed]);

        foreach ([[999, 'DK'], [0, 'DK'], [1, 'XX'], [1, 'dk']] as [$store, $country]) {
            try {
                $this->read->isOffered($store, $country);
                $this->fail("Accepted store $store, country $country.");
            } catch (RefusalException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    #[DbIsolation(true)]
    #[DataProvider('badValues')]
    public function testRefusesBadValues(array $values, string $scope, int $id, string $message): void
    {
        $rows = $this->rows();
        try {
            $this->save($values, $scope, $id);
            $this->fail('Accepted.');
        } catch (RefusalException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame($rows, $this->rows());
    }

    public static function badValues(): array
    {
        return [
            'nothing' => [[], 'default', 0, 'at least one'],
            'unknown field' => [['model' => 'x'], 'default', 0, 'Unknown setting'],
            'one good, one bad' => [['title' => 'New', 'active' => '1'], 'default', 0, 'true or false'],
            'active in a store view' => [['active' => true], 'stores', 1, 'per website'],
            'country limit in a store view' => [['allowspecific' => true], 'stores', 1, 'per website'],
            'countries in a store view' => [['specificcountry' => ['DK']], 'stores', 1, 'per website'],
            'sort order in a store view' => [['sort_order' => 1], 'stores', 1, 'per website'],
            'unknown country' => [['specificcountry' => ['DK', 'XX']], 'default', 0, 'XX'],
            'countries as text' => [['specificcountry' => 'DK'], 'default', 0, 'list'],
            'limit without countries' => [['allowspecific' => true], 'default', 0, 'at least one country'],
            'empty title' => [['title' => ' '], 'default', 0, 'title'],
            'title of two lines' => [['title' => "a\nb"], 'default', 0, 'title'],
            'sort order below 0' => [['sort_order' => -1], 'default', 0, 'sort_order'],
            'sort order as text' => [['sort_order' => '5'], 'default', 0, 'sort_order'],
            'instructions too long' => [['instructions' => str_repeat('a', 5001)], 'default', 0, 'instructions'],
            'unknown website' => [['title' => 'x'], 'websites', 999, 'No scope'],
            'default with an id' => [['title' => 'x'], 'default', 1, 'No scope'],
            'unknown scope' => [['title' => 'x'], 'website', 1, 'No scope'],
        ];
    }

    #[DbIsolation(true)]
    #[DataProvider('noCountries')]
    public function testRemovingTheLastCountryOfALimitIsRefused(?array $none): void
    {
        $this->save(['allowspecific' => true, 'specificcountry' => ['DK']], 'default', 0);

        $this->expectException(RefusalException::class);
        $this->expectExceptionMessage('at least one country');
        $this->save(['specificcountry' => $none], 'default', 0);
    }

    public static function noCountries(): array
    {
        return ['empty list' => [[]], 'inherit again' => [null]];
    }

    #[DbIsolation(true)]
    public function testCountriesCanGoTogetherWithTheLimit(): void
    {
        $this->save(['allowspecific' => true, 'specificcountry' => ['DK']], 'default', 0);
        $this->save(['allowspecific' => false, 'specificcountry' => []], 'default', 0);
        $this->assertTrue($this->read->isOffered(1, 'SE')->countryAllowed);
    }

    #[DbIsolation(true)]
    public function testRefusesWhenChangedSinceReadAlsoInAScopeAbove(): void
    {
        $revision = $this->read->get('stores', 1)->revision;
        $this->assertSame($revision, $this->read->get('stores', 1)->revision);
        $this->save(['title' => 'Other'], 'default', 0);

        $this->expectException(RefusalException::class);
        $this->expectExceptionMessage('changed since');
        $this->management->save(['title' => 'Mine'], 'stores', 1, OrderBuilder::adminId(), $revision);
    }

    public function testRefusesAnUnknownAdmin(): void
    {
        $this->expectException(RefusalException::class);
        $this->management->save(['title' => 'Mine'], 'default', 0, 999999);
    }

    #[DbIsolation(true)]
    public function testASettingFixedInTheEnvironmentIsRefusedAndShown(): void
    {
        putenv('CONFIG__DEFAULT__PAYMENT__EAN__TITLE=Fixed');
        $_ENV['CONFIG__DEFAULT__PAYMENT__EAN__TITLE'] = 'Fixed';
        try {
            $this->assertSame('file', $this->read->get('default', 0)->settings['title']->source);
            $this->expectException(RefusalException::class);
            $this->expectExceptionMessage('fixed');
            $this->save(['title' => 'Mine'], 'default', 0);
        } finally {
            putenv('CONFIG__DEFAULT__PAYMENT__EAN__TITLE');
            unset($_ENV['CONFIG__DEFAULT__PAYMENT__EAN__TITLE']);
        }
    }

    private function save(array $values, string $scope, int $id): object
    {
        return $this->management->save($values, $scope, $id, OrderBuilder::adminId());
    }

    private function facts(object $setting): array
    {
        return [$setting->value, $setting->source, $setting->inherited];
    }

    private function rows(): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);

        return $resource->getConnection()->fetchAll(
            'SELECT scope, scope_id, path, value FROM ' . $resource->getTableName('core_config_data')
            . " WHERE path LIKE 'payment/ean/%' ORDER BY config_id"
        );
    }
}
