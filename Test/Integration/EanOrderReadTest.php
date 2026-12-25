<?php
declare(strict_types=1);

namespace CodeCave\EAN\Test\Integration;

use CodeCave\EAN\Api\Data\EanOrder;
use CodeCave\EAN\Api\Data\EanOrderCriteria;
use CodeCave\EAN\Api\Data\EanReportCriteria;
use CodeCave\EAN\Api\Data\EanReportRow;
use CodeCave\EAN\Api\EanNumberInterface;
use CodeCave\EAN\Api\EanOrderReadInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Test\Integration\Support\OrderBuilder;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EanOrderReadTest extends TestCase
{
    // a period of its own, so orders of other suites never count
    private const FROM = '1999-01-01 00:00:00';
    private const TO = '1999-12-31 23:59:59';

    private EanOrderReadInterface $read;

    protected function setUp(): void
    {
        $this->read = Bootstrap::getObjectManager()->get(EanOrderReadInterface::class);
    }

    #[DbIsolation(true)]
    public function testGetReadsAllFourFieldsAndTellsWhetherTheNumberPasses(): void
    {
        $id = $this->order(['ean_ins' => 'Børnehaven Ærø', 'ean_ref' => 'Jens', 'ean_company' => 'A/S']);

        $order = $this->read->get($id);

        $this->assertSame('ean', $order->paymentMethod);
        $this->assertSame(
            ['number' => OrderBuilder::NUMBER, 'institution' => 'Børnehaven Ærø', 'reference' => 'Jens',
                'company' => 'A/S'],
            $order->details->toArray()
        );
        $this->assertTrue($order->numberValid);
        $this->assertFalse($order->invoiced);
        OrderBuilder::invoice($id);
        $this->assertTrue($this->read->get($id)->invoiced);
    }

    #[DbIsolation(true)]
    public function testGetTellsAnotherMethodFromAnEanOrderWithoutDetails(): void
    {
        $other = $this->read->get($this->order([], 'checkmo'));
        $this->assertNull($other->details);
        $this->assertSame('checkmo', $other->paymentMethod);

        foreach ([null, '', '[]', '{"method_title":"EAN"}', '{"ean_number":null}', 'a:0:{}'] as $raw) {
            $id = $this->order();
            OrderBuilder::setStoredInformation($id, $raw);
            $order = $this->read->get($id);
            $this->assertSame('', $order->details->number, (string) $raw);
            $this->assertFalse($order->numberValid);
        }
    }

    public function testGetRefusesAnUnknownOrder(): void
    {
        $this->expectException(RefusalException::class);
        $this->read->get(999999999);
    }

    #[DbIsolation(true)]
    public function testRevisionFollowsTheFieldsAndTheOrder(): void
    {
        $id = $this->order(['ean_ref' => 'one']);
        $first = $this->read->get($id)->revision;
        $this->assertSame($first, $this->read->get($id)->revision);

        OrderBuilder::setStoredInformation($id, '{"ean_number":"' . OrderBuilder::NUMBER . '","ean_ref":"two"}');
        $second = $this->read->get($id)->revision;
        $this->assertNotSame($first, $second);

        OrderBuilder::setOrder($id, ['status' => 'complete']);
        $this->assertNotSame($second, $this->read->get($id)->revision);
    }

    #[DbIsolation(true)]
    public function testSearchFindsByEachField(): void
    {
        $wanted = $this->order(['ean_ins' => 'Børnehaven ÆRØ 100%', 'ean_ref' => 'Jens O\'Neil', 'ean_company' => 'Mælk_A']);
        $this->order(['ean_number' => '5798000099999', 'ean_ins' => 'Skolen 1000', 'ean_ref' => 'Kim', 'ean_company' => 'MælkXA']);
        $this->order([], 'checkmo');

        $this->assertSame([$wanted], $this->ids(['number' => "5798 000-0123\u{2013}45"]));
        $this->assertSame([$wanted], $this->ids(['institution' => 'børnehaven ærø']));
        $this->assertSame([$wanted], $this->ids(['institution' => '100%']));
        $this->assertSame([$wanted], $this->ids(['reference' => 'o\'neil']));
        $this->assertSame([$wanted], $this->ids(['company' => 'k_a']));
        $this->assertSame([], $this->ids(['institution' => 'ærø', 'reference' => 'kim']));
        $this->assertCount(2, $this->ids([]));
    }

    #[DbIsolation(true)]
    #[DataProvider('storedNumbers')]
    public function testDatabaseCleansANumberAsTheServiceDoes(string $stored): void
    {
        $id = $this->order();
        OrderBuilder::setStoredInformation($id, json_encode(['ean_number' => $stored]));
        $cleaned = Bootstrap::getObjectManager()->get(EanNumberInterface::class)->clean($stored);

        $this->assertSame([$id], $this->ids(['number' => $cleaned]));
        $rows = $this->report(EanReportCriteria::GROUP_NUMBER);
        $this->assertSame([$cleaned], array_map(static fn (EanReportRow $row) => $row->group, $rows));
    }

    public static function storedNumbers(): array
    {
        return [
            'spaces' => ['5798 0000 12345'],
            'tab and newline' => ["5798000\t012345\n"],
            'no-break space' => ["5798\u{00A0}000012345"],
            'thin space' => ["5798\u{2009}000012345"],
            'line separator' => ["5798\u{2028}000012345"],
            'next line' => ["5798\u{0085}000012345"],
            'dashes' => ["57-98\u{2010}00\u{2011}00\u{2013}12\u{2014}345"],
            'minus sign stays' => ["5798\u{2212}000012345"],
            'zero width space stays' => ["5798\u{200B}000012345"],
            'letters stay' => ['57A8-000012345'],
        ];
    }

    #[DbIsolation(true)]
    public function testSearchListsOrdersWithoutAUsableNumber(): void
    {
        $this->order();
        $bad = [];
        foreach (['{"ean_number":""}', '{"ean_number":"5798 000012345"}', '{"ean_number":"5798000012345\n"}',
            '{"ean_number":null}', '[]', null, 'a:0:{}'] as $raw) {
            $bad[] = $id = $this->order();
            OrderBuilder::setStoredInformation($id, $raw);
        }

        $this->assertSame(array_reverse($bad), $this->ids(['invalidNumberOnly' => true]));
        foreach ($bad as $id) {
            $this->assertFalse($this->read->get($id)->numberValid);
        }
    }

    #[DbIsolation(true)]
    public function testSearchPagesNewestFirstWithoutGapsAndCountsAll(): void
    {
        $ids = [$this->order(), $this->order(), $this->order()];

        $first = $this->read->search(new EanOrderCriteria(self::FROM, self::TO, pageSize: 2));
        $second = $this->read->search(
            new EanOrderCriteria(self::FROM, self::TO, pageSize: 2, beforeOrderId: $first->nextBeforeOrderId)
        );

        $found = array_map(static fn (EanOrder $o) => $o->orderId, array_merge($first->orders, $second->orders));
        $this->assertSame(array_reverse($ids), $found);
        $this->assertSame([3, 3], [$first->totalCount, $second->totalCount]);
        $this->assertNull($second->nextBeforeOrderId);
    }

    #[DbIsolation(true)]
    public function testSearchLimitsByPeriodStoreAndStatus(): void
    {
        $id = $this->order();
        OrderBuilder::setOrder($id, ['created_at' => '1999-03-01 00:00:00', 'status' => 'complete']);

        $this->assertSame([$id], $this->ids(['statuses' => ['complete'], 'storeIds' => [1]]));
        $this->assertSame([], $this->ids(['statuses' => ['pending']]));
        $this->assertSame([], $this->ids(['storeIds' => [999]]));
        $this->assertSame([$id], $this->ids(['createdFrom' => '1999-03-01 00:00:00', 'createdTo' => '1999-03-01 00:00:00']));
        $this->assertSame([], $this->ids(['createdFrom' => '1999-03-01 00:00:01']));
        $this->assertSame([], $this->ids(['createdTo' => '1999-02-28 23:59:59']));
    }

    #[DataProvider('badCriteria')]
    public function testSearchRefusesBadFilters(array $criteria): void
    {
        $this->expectException(RefusalException::class);
        $this->read->search(new EanOrderCriteria(...$criteria));
    }

    public static function badCriteria(): array
    {
        return [
            'page size 0' => [['pageSize' => 0]],
            'page size 101' => [['pageSize' => 101]],
            'date without time' => [['createdFrom' => '2026-01-01']],
            'no such day' => [['createdTo' => '2026-02-30 00:00:00']],
            'turned round' => [['createdFrom' => '2026-02-02 00:00:00', 'createdTo' => '2026-02-01 00:00:00']],
            'number of dashes' => [['number' => ' - ']],
            'empty institution' => [['institution' => ' ']],
        ];
    }

    #[DbIsolation(true)]
    public function testReportGroupsAndLeavesCanceledOrdersOut(): void
    {
        $march = $this->order(['ean_ins' => 'Skolen']);
        OrderBuilder::setOrder($march, ['created_at' => '1999-03-31 23:59:59', 'base_grand_total' => 100]);
        $april = $this->order(['ean_ins' => ' skolen ', 'ean_number' => '5798000099999']);
        OrderBuilder::setOrder($april, ['created_at' => '1999-04-01 00:00:00', 'base_grand_total' => 50]);
        $kindergarten = $this->order(['ean_ins' => 'Børnehaven']);
        OrderBuilder::setOrder($kindergarten, ['created_at' => '1999-04-02 00:00:00', 'base_grand_total' => 200]);
        $canceled = $this->order(['ean_ins' => 'Skolen']);
        OrderBuilder::setOrder($canceled, ['state' => 'canceled', 'status' => 'canceled', 'base_grand_total' => 999]);

        $byInstitution = $this->report(EanReportCriteria::GROUP_INSTITUTION);
        $this->assertSame(
            [['Børnehaven', 1, 200.0], ['skolen', 2, 150.0]],
            array_map(static fn (EanReportRow $r) => [mb_strtolower($r->group) === 'skolen' ? 'skolen' : $r->group,
                $r->orders, $r->baseGrandTotal], $byInstitution)
        );
        $this->assertSame('1999-03-31 23:59:59', $byInstitution[1]->firstOrderAt);
        $this->assertSame('1999-04-01 00:00:00', $byInstitution[1]->lastOrderAt);
        $this->assertSame(1, $byInstitution[0]->websiteId);
        $this->assertSame('USD', $byInstitution[0]->baseCurrencyCode);

        $this->assertSame(
            [['1999-04', 2, 250.0], ['1999-03', 1, 100.0]],
            $this->figures($this->report(EanReportCriteria::GROUP_MONTH))
        );
        $this->assertSame(
            [[OrderBuilder::NUMBER, 2, 300.0], ['5798000099999', 1, 50.0]],
            $this->figures($this->report(EanReportCriteria::GROUP_NUMBER))
        );
        $this->assertSame([['1', 3, 350.0]], $this->figures($this->report(EanReportCriteria::GROUP_STORE)));
        $this->assertSame(
            ['skolen', 'børnehaven'],
            array_map(static fn (EanReportRow $r) => mb_strtolower($r->group), $this->report(
                EanReportCriteria::GROUP_INSTITUTION,
                ['sort' => EanReportCriteria::SORT_ORDERS]
            ))
        );
        $this->assertSame(
            [['1', 1, 999.0]],
            $this->figures($this->report(EanReportCriteria::GROUP_STORE, ['statuses' => ['canceled']]))
        );
    }

    #[DbIsolation(true)]
    public function testReportPagesAndCountsGroups(): void
    {
        $this->order(['ean_ins' => 'A']);
        $this->order(['ean_ins' => 'B']);
        $empty = $this->order();
        OrderBuilder::setStoredInformation($empty, '[]');

        $seen = [];
        foreach ([1, 2, 3] as $page) {
            $result = $this->read->report(new EanReportCriteria('institution', self::FROM, self::TO, pageSize: 1, page: $page));
            $this->assertSame(3, $result->totalRows);
            $seen[] = $result->rows[0]->group;
        }
        sort($seen);
        $this->assertSame([null, 'A', 'B'], $seen);
        $beyond = $this->read->report(new EanReportCriteria('institution', self::FROM, self::TO, pageSize: 1, page: 4));
        $this->assertSame([], $beyond->rows);
    }

    public function testReportRefusesUnknownGroupSortAndPage(): void
    {
        foreach ([['reference'], ['month', 'sort' => 'name'], ['month', 'page' => 0], ['month', 'pageSize' => 101]] as $bad) {
            try {
                $this->read->report(new EanReportCriteria(...$bad));
                $this->fail('Accepted: ' . json_encode($bad));
            } catch (RefusalException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    private function order(array $fields = [], string $method = 'ean'): int
    {
        $id = OrderBuilder::place($method, $fields);
        OrderBuilder::setOrder($id, ['created_at' => '1999-06-15 12:00:00']);

        return $id;
    }

    private function ids(array $filters): array
    {
        $page = $this->read->search(
            new EanOrderCriteria(...($filters + ['createdFrom' => self::FROM, 'createdTo' => self::TO]))
        );
        $this->assertSame($page->totalCount, count($page->orders));

        return array_map(static fn (EanOrder $order) => $order->orderId, $page->orders);
    }

    private function report(string $groupBy, array $criteria = []): array
    {
        return $this->read->report(new EanReportCriteria(
            ...(['groupBy' => $groupBy, 'createdFrom' => self::FROM, 'createdTo' => self::TO] + $criteria)
        ))->rows;
    }

    private function figures(array $rows): array
    {
        return array_map(static fn (EanReportRow $r) => [$r->group, $r->orders, $r->baseGrandTotal], $rows);
    }
}
