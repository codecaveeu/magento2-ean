<?php
declare(strict_types=1);

namespace CodeCave\EAN\Test\Unit\Model;

use CodeCave\EAN\Model\EanNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EanNumberTest extends TestCase
{
    /**
     * @dataProvider typed
     */
    #[DataProvider('typed')]
    public function testCleansAndChecks(string $typed, string $cleaned, bool $valid): void
    {
        $eanNumber = new EanNumber();

        $this->assertSame($cleaned, $eanNumber->clean($typed));
        $this->assertSame($valid, $eanNumber->isValid($eanNumber->clean($typed)));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function typed(): array
    {
        return [
            'clean' => ['5798000012345', '5798000012345', true],
            'spaces and dashes' => [" 5798 000-012345\n", '5798000012345', true],
            'no-break space and en dash' => ["5798\u{00A0}000\u{2013}012345", '5798000012345', true],
            'empty' => ['', '', false],
            'only spaces' => ['  ', '', false],
            'letters' => ['579800001234A', '579800001234A', false],
            '12 digits' => ['579800001234', '579800001234', false],
            '14 digits' => ['57980000123456', '57980000123456', false],
            'Arabic digits' => ["\u{0665}798000012345", "\u{0665}798000012345", false],
            'not UTF-8' => ["5798\xFF00012345", "5798\xFF00012345", false],
        ];
    }

    public function testTheCheckItselfDoesNotClean(): void
    {
        $eanNumber = new EanNumber();

        $this->assertFalse($eanNumber->isValid('5798 000012345'));
        $this->assertFalse($eanNumber->isValid("5798000012345\n"));
    }
}
