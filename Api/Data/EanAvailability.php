<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * Whether a store view offers EAN to a billing country
 *
 * @api
 */
class EanAvailability
{
    /**
     * @param bool $offered both of the following
     * @param bool $active the method is switched on in the store view
     * @param bool $countryAllowed the country limit lets this country through
     */
    public function __construct(
        public readonly bool $offered,
        public readonly bool $active,
        public readonly bool $countryAllowed
    ) {
    }
}
