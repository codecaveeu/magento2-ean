<?php
declare(strict_types=1);

namespace CodeCave\EAN\Model;

use CodeCave\EAN\Api\EanNumberInterface;

class EanNumber implements EanNumberInterface
{
    /**
     * @inheritdoc
     */
    public function clean(string $number): string
    {
        // null means the text is not UTF-8: it stays as typed and fails the check
        return preg_replace('/[\s\p{Pd}]+/u', '', $number) ?? $number;
    }

    /**
     * @inheritdoc
     */
    public function isValid(string $number): bool
    {
        return preg_match('/^[0-9]{' . self::DIGITS . '}\z/', $number) === 1;
    }
}
