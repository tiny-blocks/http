<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Exceptions\BaseUrlIsNotHttps;

final class BaseUrlIsNotHttpsTest extends TestCase
{
    public function testCreateThenTheMessageNamesNoBaseUrl(): void
    {
        /** @Given the reason of a refusal without its base URL */
        $expected = 'Base URL is not https. An http:// or empty base URL is refused when only https is accepted.';

        /** @When a refusal is created without the base URL */
        $refusal = BaseUrlIsNotHttps::create();

        /** @Then the message is the reason alone */
        self::assertSame($expected, $refusal->getMessage());
    }

    #[DataProvider('refusedBaseUrls')]
    public function testForWhenBaseUrlGivenThenTheMessageNamesItsAddress(string $url, string $expected): void
    {
        /** @Given the reason of a refusal that names the base URL */
        $template = 'Base URL <%s> is not https. An http:// or empty base URL is refused when only https is accepted.';

        /** @When a refusal is created for the base URL */
        $refusal = BaseUrlIsNotHttps::for(url: $url);

        /** @Then the message names it as expected */
        self::assertSame(sprintf($template, $expected), $refusal->getMessage());
    }

    public static function refusedBaseUrls(): array
    {
        return [
            'empty'                           => ['', ''],
            'a port and a path'               => ['http://api.test:8080/v1', 'http://api.test:8080/v1'],
            'a secret in the path'            => ['http://api.test/hooks/SECRET', 'http://api.test/hooks/SECRET'],
            'credentials, query and fragment' => ['http://user:SECRET@api.test?key=SECRET#SECRET', 'http://api.test']
        ];
    }
}
