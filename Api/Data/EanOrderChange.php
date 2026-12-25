<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * What a correction changes, or would change
 *
 * @api
 */
class EanOrderChange
{
    /**
     * @param EanOrder $before
     * @param EanDetails $after
     * @param string[] $changedFields names from EanDetails; empty when the order already holds the details
     * @param EanOrder|null $stored the order read again after saving; null for a preview or when nothing changed
     */
    public function __construct(
        public readonly EanOrder $before,
        public readonly EanDetails $after,
        public readonly array $changedFields,
        public readonly ?EanOrder $stored
    ) {
    }
}
