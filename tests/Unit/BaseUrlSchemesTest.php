<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\BaseUrlSchemes;

final class BaseUrlSchemesTest extends TestCase
{
    #[DataProvider('acceptedBaseUrls')]
    public function testAcceptsWhenSchemeIsAmongThemThenIsTrue(string $baseUrl, BaseUrlSchemes $schemes): void
    {
        /** @Given a base URL using one of the schemes */
        /** @When asking whether it is accepted */
        $isAccepted = $schemes->accepts(baseUrl: $baseUrl);

        /** @Then it is */
        self::assertTrue($isAccepted);
    }

    #[DataProvider('refusedBaseUrls')]
    public function testAcceptsWhenSchemeIsNotAmongThemThenIsFalse(string $baseUrl, BaseUrlSchemes $schemes): void
    {
        /** @Given a base URL using none of the schemes */
        /** @When asking whether it is accepted */
        $isAccepted = $schemes->accepts(baseUrl: $baseUrl);

        /** @Then it is not */
        self::assertFalse($isAccepted);
    }

    public static function refusedBaseUrls(): array
    {
        return [
            'http, https only'               => ['http://api.example.com', BaseUrlSchemes::HTTPS_ONLY],
            'empty, https only'              => ['', BaseUrlSchemes::HTTPS_ONLY],
            'a scheme alone, https only'     => ['https:api.example.com', BaseUrlSchemes::HTTPS_ONLY],
            'https in the path, https only'  => ['api.example.com/https://', BaseUrlSchemes::HTTPS_ONLY],
            'ftp, http and https'            => ['ftp://api.example.com', BaseUrlSchemes::HTTP_AND_HTTPS],
            'a line feed, http and https'    => ["\n", BaseUrlSchemes::HTTP_AND_HTTPS],
            'http in a path, http and https' => ['api.example.com/http://', BaseUrlSchemes::HTTP_AND_HTTPS]
        ];
    }

    public static function acceptedBaseUrls(): array
    {
        return [
            'https, https only'             => ['https://api.example.com', BaseUrlSchemes::HTTPS_ONLY],
            'capitalized https, https only' => ['HTTPS://api.example.com', BaseUrlSchemes::HTTPS_ONLY],
            'http, http and https'          => ['http://api.example.com', BaseUrlSchemes::HTTP_AND_HTTPS],
            'https, http and https'         => ['https://api.example.com', BaseUrlSchemes::HTTP_AND_HTTPS],
            'capitalized, http and https'   => ['HTTP://api.example.com', BaseUrlSchemes::HTTP_AND_HTTPS],
            'empty, http and https'         => ['', BaseUrlSchemes::HTTP_AND_HTTPS]
        ];
    }
}
