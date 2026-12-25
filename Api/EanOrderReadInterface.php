<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api;

use CodeCave\EAN\Api\Data\EanOrder;
use CodeCave\EAN\Api\Data\EanOrderCriteria;
use CodeCave\EAN\Api\Data\EanOrderPage;
use CodeCave\EAN\Api\Data\EanReportCriteria;
use CodeCave\EAN\Api\Data\EanReportPage;
use CodeCave\EAN\Exception\RefusalException;

/**
 * Reads orders paid with EAN. Changes nothing.
 *
 * @api
 */
interface EanOrderReadInterface
{
    /**
     * One order; its details are null when it was not paid with EAN
     *
     * @param int $orderId
     * @return EanOrder
     * @throws RefusalException when the order does not exist
     */
    public function get(int $orderId): EanOrder;

    /**
     * EAN orders that match, newest first
     *
     * @param EanOrderCriteria $criteria
     * @return EanOrderPage
     * @throws RefusalException when a filter is out of its bounds
     */
    public function search(EanOrderCriteria $criteria): EanOrderPage;

    /**
     * Counts and base currency totals of EAN orders per group, website and base currency
     *
     * @param EanReportCriteria $criteria
     * @return EanReportPage
     * @throws RefusalException when a filter is out of its bounds
     */
    public function report(EanReportCriteria $criteria): EanReportPage;
}
