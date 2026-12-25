<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api;

use CodeCave\EAN\Api\Data\EanDetails;
use CodeCave\EAN\Api\Data\EanOrderChange;
use CodeCave\EAN\Exception\RefusalException;

/**
 * Corrects the EAN details of an order that was paid with EAN. Sends no mail.
 *
 * Refused: other payment methods, canceled and closed orders, and a number that is not 13 digits after clean-up.
 * An invoiced order can be corrected; an invoice already sent keeps the old details.
 *
 * @api
 */
interface EanOrderManagementInterface
{
    public const MAX_LENGTH = 255;

    /**
     * What update() would change, without writing
     *
     * @param int $orderId
     * @param EanDetails $details
     * @return EanOrderChange
     * @throws RefusalException
     */
    public function preview(int $orderId, EanDetails $details): EanOrderChange;

    /**
     * Save the details and add an order comment with the admin, the names of the changed fields and the reason
     *
     * @param int $orderId
     * @param EanDetails $details
     * @param int $adminUserId an active admin user
     * @param string $reason one line, without any of the old or new values
     * @param string|null $expectedRevision EanOrder::$revision as read before; refused when the order has changed since
     * @return EanOrderChange
     * @throws RefusalException
     */
    public function update(
        int $orderId,
        EanDetails $details,
        int $adminUserId,
        string $reason,
        ?string $expectedRevision = null
    ): EanOrderChange;
}
