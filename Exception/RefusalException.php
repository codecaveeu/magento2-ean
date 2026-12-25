<?php
declare(strict_types=1);

namespace CodeCave\EAN\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * A service of this module refused a call and wrote nothing. The message names the reason and never holds EAN details.
 *
 * @api
 */
class RefusalException extends LocalizedException
{
}
