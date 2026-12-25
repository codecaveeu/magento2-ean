<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api\Data;

/**
 * The four EAN fields of an order. In a change, null leaves the field as it is.
 *
 * @api
 */
class EanDetails
{
    public const NUMBER = 'number';
    public const INSTITUTION = 'institution';
    public const REFERENCE = 'reference';
    public const COMPANY = 'company';

    /**
     * @param string|null $number
     * @param string|null $institution
     * @param string|null $reference
     * @param string|null $company
     */
    public function __construct(
        public readonly ?string $number = null,
        public readonly ?string $institution = null,
        public readonly ?string $reference = null,
        public readonly ?string $company = null
    ) {
    }

    /**
     * The fields by name
     *
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            self::NUMBER => $this->number,
            self::INSTITUTION => $this->institution,
            self::REFERENCE => $this->reference,
            self::COMPANY => $this->company,
        ];
    }
}
