<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * What a settings change does, or would do
 *
 * @api
 */
class EanSettingsChange
{
    /**
     * @param EanSettings $before
     * @param EanSettings $after read again after saving; worked out for a preview
     * @param string[] $changedFields fields whose value or inheritance changes at this scope
     */
    public function __construct(
        public readonly EanSettings $before,
        public readonly EanSettings $after,
        public readonly array $changedFields
    ) {
    }
}
