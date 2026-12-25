<?php
declare(strict_types=1);

namespace CodeCave\EAN\Test\Integration;

use CodeCave\EAN\Api\Data\EanDetails;
use CodeCave\EAN\Api\EanOrderManagementInterface;
use CodeCave\EAN\Api\EanOrderReadInterface;
use CodeCave\EAN\Exception\RefusalException;
use CodeCave\EAN\Test\Integration\Support\OrderBuilder;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderPaymentRepositoryInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EanOrderManagementTest extends TestCase
{
    private const NEW_NUMBER = '5798000099999';

    private EanOrderManagementInterface $management;

    protected function setUp(): void
    {
        $this->management = Bootstrap::getObjectManager()->create(EanOrderManagementInterface::class);
    }

    #[DbIsolation(true)]
    public function testUpdateSavesTheCleanedDetailsAndCommentsWithoutValues(): void
    {
        $id = OrderBuilder::place('ean', ['ean_ref' => 'Jens Hansen', 'other_key' => 'kept']);

        $change = $this->management->update(
            $id,
            new EanDetails(' 5798 000-099999 ', ' Skolen ', null, 'Kommunen'),
            OrderBuilder::adminId(),
            'Invoice was rejected'
        );

        $this->assertSame(['number', 'institution', 'company'], $change->changedFields);
        $this->assertSame(self::NEW_NUMBER, $change->stored->details->number);
        $stored = OrderBuilder::storedInformation($id);
        $this->assertSame(
            [self::NEW_NUMBER, 'Skolen', 'Jens Hansen', 'Kommunen', 'kept'],
            [$stored['ean_number'], $stored['ean_ins'], $stored['ean_ref'], $stored['ean_company'], $stored['other_key']]
        );
        $comments = OrderBuilder::comments($id);
        $comment = end($comments);
        $this->assertSame(
            'EAN details changed by admin user ' . \Magento\TestFramework\Bootstrap::ADMIN_NAME
            . ': EAN number, institution, company. Reason: Invoice was rejected',
            $comment['comment']
        );
        $this->assertSame(['0', '0'], [(string) $comment['is_customer_notified'], (string) $comment['is_visible_on_front']]);
        $order = Bootstrap::getObjectManager()->create(OrderRepositoryInterface::class)->get($id);
        $this->assertSame($order->getStatus(), $comment['status']);
        $this->assertSame(self::NEW_NUMBER, $order->getPayment()->getAdditionalInformation('ean_number'));
    }

    #[DbIsolation(true)]
    public function testPreviewWritesNothing(): void
    {
        $id = OrderBuilder::place();
        $before = [OrderBuilder::storedInformation($id), OrderBuilder::comments($id)];

        $change = $this->management->preview($id, new EanDetails(self::NEW_NUMBER));

        $this->assertSame(['number'], $change->changedFields);
        $this->assertSame(self::NEW_NUMBER, $change->after->number);
        $this->assertNull($change->stored);
        $this->assertSame($before, [OrderBuilder::storedInformation($id), OrderBuilder::comments($id)]);
    }

    #[DbIsolation(true)]
    public function testSameDetailsChangeNothingAndLeaveNoComment(): void
    {
        $id = OrderBuilder::place();
        $comments = OrderBuilder::comments($id);

        $change = $this->update($id, new EanDetails('5798 0000 12345'));

        $this->assertSame([], $change->changedFields);
        $this->assertSame($comments, OrderBuilder::comments($id));
    }

    #[DbIsolation(true)]
    public function testFillsAnOrderThatWasSwitchedToEanWithoutDetails(): void
    {
        $id = OrderBuilder::place();
        OrderBuilder::setStoredInformation($id, '{"method_title":"EAN"}');

        $this->update($id, new EanDetails(self::NEW_NUMBER, 'Skolen', 'Kim', ''));

        $stored = OrderBuilder::storedInformation($id);
        $this->assertSame([self::NEW_NUMBER, 'Skolen', 'Kim', 'EAN'], [
            $stored['ean_number'], $stored['ean_ins'], $stored['ean_ref'], $stored['method_title'],
        ]);
    }

    #[DbIsolation(true)]
    public function testAnInvoicedOrderCanBeCorrected(): void
    {
        $id = OrderBuilder::place();
        OrderBuilder::invoice($id);

        $change = $this->update($id, new EanDetails(self::NEW_NUMBER));

        $this->assertTrue($change->before->invoiced);
        $this->assertSame(self::NEW_NUMBER, $change->stored->details->number);
    }

    #[DbIsolation(true)]
    public function testRefusesAnotherPaymentMethod(): void
    {
        $this->assertRefused(OrderBuilder::place('checkmo'), new EanDetails(self::NEW_NUMBER), 'not paid with EAN');
    }

    #[DbIsolation(true)]
    #[DataProvider('endStates')]
    public function testRefusesAnEndedOrder(string $state): void
    {
        $id = OrderBuilder::place();
        OrderBuilder::setOrder($id, ['state' => $state, 'status' => $state]);
        $this->assertRefused($id, new EanDetails(self::NEW_NUMBER), $state);
    }

    public static function endStates(): array
    {
        return ['canceled' => ['canceled'], 'closed' => ['closed']];
    }

    #[DbIsolation(true)]
    public function testRefusesAnUnknownOrder(): void
    {
        $this->assertRefused(999999999, new EanDetails(self::NEW_NUMBER), 'No order');
    }

    #[DbIsolation(true)]
    #[DataProvider('badDetails')]
    public function testRefusesBadDetails(array $details, string $message): void
    {
        $this->assertRefused(OrderBuilder::place(), new EanDetails(...$details), $message);
    }

    public static function badDetails(): array
    {
        return [
            'nothing sent' => [[], 'at least one'],
            '12 digits' => [['number' => '579800001234'], 'exactly 13 digits'],
            'emptied number' => [['number' => ''], 'exactly 13 digits'],
            'two lines' => [['reference' => "a\nb"], 'one line'],
            'too long' => [['institution' => str_repeat('ø', 256)], '255'],
            'not UTF-8' => [['company' => "\xFF"], 'one line'],
        ];
    }

    #[DbIsolation(true)]
    public function testRefusesWhenTheOrderChangedSinceItWasRead(): void
    {
        $id = OrderBuilder::place();
        $revision = Bootstrap::getObjectManager()->get(EanOrderReadInterface::class)->get($id)->revision;
        $this->update($id, new EanDetails(null, null, 'First'), $revision);

        try {
            $this->update($id, new EanDetails(null, null, 'Second'), $revision);
            $this->fail('A second change with the same revision was accepted.');
        } catch (RefusalException $e) {
            $this->assertStringContainsString('has changed since', $e->getMessage());
        }
        $this->assertSame('First', OrderBuilder::storedInformation($id)['ean_ref']);
    }

    #[DbIsolation(true)]
    #[DataProvider('badReasons')]
    public function testRefusesAReasonThatRepeatsAValueOrIsNoLine(string $reason): void
    {
        $id = OrderBuilder::place('ean', ['ean_ref' => 'Jens Hansen', 'ean_company' => 'Testby Kommune']);
        $this->assertRefused($id, new EanDetails(self::NEW_NUMBER, null, 'Kim'), 'reason', $reason);
    }

    public static function badReasons(): array
    {
        return [
            'old number, spaced' => ['was 5798 0000-12345'],
            'new number' => ['now ' . self::NEW_NUMBER],
            'old reference' => ['not JENS HANSEN any more'],
            'company that stays as it is' => ['for testby kommune'],
            'empty' => [''],
            'two lines' => ["a\nb"],
            'too long' => [str_repeat('a', 256)],
        ];
    }

    #[DbIsolation(true)]
    public function testAReasonMayHoldAValueOfTwoLettersInsideAWord(): void
    {
        $change = $this->management->update(
            OrderBuilder::place(),
            new EanDetails(null, 'AB'),
            OrderBuilder::adminId(),
            'Abroad'
        );
        $this->assertSame(['institution'], $change->changedFields);
    }

    #[DbIsolation(true)]
    public function testRefusesAnUnknownOrInactiveAdmin(): void
    {
        $id = OrderBuilder::place();
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $adminId = OrderBuilder::adminId();
        foreach ([0, -1, 999999] as $unknown) {
            $this->assertRefused($id, new EanDetails(self::NEW_NUMBER), 'admin', 'Test', $unknown);
        }
        $resource->getConnection()->update($resource->getTableName('admin_user'), ['is_active' => 0], ['user_id = ?' => $adminId]);
        $this->assertRefused($id, new EanDetails(self::NEW_NUMBER), 'admin', 'Test', $adminId);
    }

    #[DbIsolation(false)]
    public function testAFailedCommentTakesTheDetailsBack(): void
    {
        $id = OrderBuilder::place();
        $history = $this->createStub(OrderStatusHistoryRepositoryInterface::class);
        $history->method('save')->willThrowException(new \RuntimeException('comment failed'));
        $management = Bootstrap::getObjectManager()->create(
            EanOrderManagementInterface::class,
            ['historyRepository' => $history]
        );

        try {
            $management->update($id, new EanDetails(self::NEW_NUMBER), OrderBuilder::adminId(), 'Test');
            $this->fail('The failure was swallowed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('comment failed', $e->getMessage());
        }
        $this->assertSame(OrderBuilder::NUMBER, OrderBuilder::storedInformation($id)['ean_number']);
    }

    #[DbIsolation(false)]
    public function testDetailsThatDoNotReadBackAreNotSavedAndLeaveNoComment(): void
    {
        $id = OrderBuilder::place();
        $comments = OrderBuilder::comments($id);
        $management = Bootstrap::getObjectManager()->create(
            EanOrderManagementInterface::class,
            ['paymentRepository' => $this->createStub(OrderPaymentRepositoryInterface::class)]
        );

        try {
            $management->update($id, new EanDetails(self::NEW_NUMBER), OrderBuilder::adminId(), 'Test');
            $this->fail('A lost write was answered as saved.');
        } catch (LocalizedException $e) {
            $this->assertStringContainsString('nothing was saved', $e->getMessage());
        }
        $this->assertSame($comments, OrderBuilder::comments($id));
    }

    private function update(int $id, EanDetails $details, ?string $revision = null): object
    {
        return $this->management->update($id, $details, OrderBuilder::adminId(), 'Test', $revision);
    }

    private function assertRefused(
        int $id,
        EanDetails $details,
        string $message,
        string $reason = 'Test',
        ?int $adminId = null
    ): void {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $rows = static fn (): array => $resource->getConnection()->fetchAll(
            'SELECT additional_information FROM ' . $resource->getTableName('sales_order_payment')
            . ' WHERE parent_id = ' . $id
        );
        $before = $rows();
        try {
            $this->management->update($id, $details, $adminId ?? OrderBuilder::adminId(), $reason);
            $this->fail('Accepted, expected: ' . $message);
        } catch (RefusalException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame($before, $rows());
    }
}
