<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * One page of report rows
 *
 * @api
 */
class EanReportPage
{
    /**
     * @param EanReportRow[] $rows
     * @param int $totalRows rows on all pages
     */
    public function __construct(public readonly array $rows, public readonly int $totalRows)
    {
    }
}
