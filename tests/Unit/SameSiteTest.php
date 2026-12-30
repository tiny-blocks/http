<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\SameSite;

final class SameSiteTest extends TestCase
{
    #[DataProvider('sameSiteValueProvider')]
    public function testValueWhenEnumCaseGivenThenMatchesHeaderSpelling(SameSite $sameSite, string $expected): void
    {
        /** @Given a SameSite enum case */
        /** @When the backed value is read */
        $actual = $sameSite->value;

        /** @Then the value matches the casing expected by the Set-Cookie header */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('secureRequirementProvider')]
    public function testRequiresSecureWhenEnumCaseGivenThenOnlyNoneRequiresIt(SameSite $sameSite, bool $expected): void
    {
        /** @Given a SameSite enum case */
        /** @When asking whether the cookie must be Secure */
        $actual = $sameSite->requiresSecure();

        /** @Then only the None strategy requires it */
        self::assertSame($expected, $actual);
    }

    public static function sameSiteValueProvider(): array
    {
        return [
            'Lax strategy'    => [SameSite::LAX, 'Lax'],
            'None strategy'   => [SameSite::NONE, 'None'],
            'Strict strategy' => [SameSite::STRICT, 'Strict']
        ];
    }

    public static function secureRequirementProvider(): array
    {
        return [
            'Lax strategy'    => [SameSite::LAX, false],
            'None strategy'   => [SameSite::NONE, true],
            'Strict strategy' => [SameSite::STRICT, false]
        ];
    }
}
