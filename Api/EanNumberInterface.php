<?php
declare(strict_types=1);

namespace CodeCave\EAN\Api;

/**
 * The one rule for an EAN location number, shared by checkout and every service of this module.
 *
 * @api
 */
interface EanNumberInterface
{
    public const DIGITS = 13;

    /**
     * Remove white space and dashes, as checkout does before it checks the number
     *
     * @param string $number
     * @return string
     */
    public function clean(string $number): string;

    /**
     * Whether the number is exactly 13 digits as it stands
     *
     * @param string $number
     * @return bool
     */
    public function isValid(string $number): bool;
}
