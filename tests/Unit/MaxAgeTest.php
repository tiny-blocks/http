<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\MaxAge;
use TinyBlocks\Http\ResponseCacheDirectives;

final class MaxAgeTest extends TestCase
{
    public function testMaxAgeWhenSecondsGivenThenEmitsThemAsIs(): void
    {
        /** @Given a lifetime that no case names */
        $seconds = 90;

        /** @When building the max-age directive from it */
        $directive = ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: $seconds);

        /** @Then the directive carries those seconds */
        self::assertSame('max-age=90', $directive->toString());
    }

    #[DataProvider('directiveLifetimes')]
    public function testMaxAgeWhenNamedLifetimeGivenThenEmitsItsSeconds(MaxAge $maxAge, string $expected): void
    {
        /** @Given a named lifetime bound by the data provider */

        /** @When building the max-age directive from it */
        $directive = ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: $maxAge);

        /** @Then the directive carries the seconds of that lifetime */
        self::assertSame($expected, $directive->toString());
    }

    public function testStaleIfErrorForWhenSecondsGivenThenEmitsThemAsIs(): void
    {
        /** @Given a period that no case names */
        $seconds = 90;

        /** @When building the stale-if-error directive from it */
        $directive = ResponseCacheDirectives::staleIfErrorFor(seconds: $seconds);

        /** @Then the directive carries those seconds */
        self::assertSame('stale-if-error=90', $directive->toString());
    }

    #[DataProvider('cookieLifetimes')]
    public function testWithMaxAgeWhenNamedLifetimeGivenThenEmitsItsSeconds(MaxAge $maxAge, string $expected): void
    {
        /** @Given a cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @When its Max-Age is set from a named lifetime */
        $updated = $cookie->withMaxAge(seconds: $maxAge);

        /** @Then the cookie carries the seconds of that lifetime */
        self::assertSame(['Set-Cookie' => [$expected]], $updated->toArray());
    }

    #[DataProvider('stalePeriods')]
    public function testStaleIfErrorForWhenNamedLifetimeGivenThenEmitsItsSeconds(
        MaxAge $seconds,
        string $expected
    ): void {
        /** @Given a named lifetime bound by the data provider */

        /** @When building the stale-if-error directive from it */
        $directive = ResponseCacheDirectives::staleIfErrorFor(seconds: $seconds);

        /** @Then the directive carries the seconds of that lifetime */
        self::assertSame($expected, $directive->toString());
    }

    public static function stalePeriods(): array
    {
        return [
            'One minute' => ['seconds' => MaxAge::ONE_MINUTE, 'expected' => 'stale-if-error=60'],
            'One day'    => ['seconds' => MaxAge::ONE_DAY, 'expected' => 'stale-if-error=86400']
        ];
    }

    public static function cookieLifetimes(): array
    {
        return [
            'One minute'   => ['maxAge' => MaxAge::ONE_MINUTE, 'expected' => 'session=abc; Max-Age=60'],
            'Five minutes' => ['maxAge' => MaxAge::FIVE_MINUTES, 'expected' => 'session=abc; Max-Age=300'],
            'Ten minutes'  => ['maxAge' => MaxAge::TEN_MINUTES, 'expected' => 'session=abc; Max-Age=600'],
            'One hour'     => ['maxAge' => MaxAge::ONE_HOUR, 'expected' => 'session=abc; Max-Age=3600'],
            'One day'      => ['maxAge' => MaxAge::ONE_DAY, 'expected' => 'session=abc; Max-Age=86400'],
            'One week'     => ['maxAge' => MaxAge::ONE_WEEK, 'expected' => 'session=abc; Max-Age=604800'],
            'Thirty days'  => ['maxAge' => MaxAge::THIRTY_DAYS, 'expected' => 'session=abc; Max-Age=2592000'],
            'One year'     => ['maxAge' => MaxAge::ONE_YEAR, 'expected' => 'session=abc; Max-Age=31536000']
        ];
    }

    public static function directiveLifetimes(): array
    {
        return [
            'One minute'   => ['maxAge' => MaxAge::ONE_MINUTE, 'expected' => 'max-age=60'],
            'Five minutes' => ['maxAge' => MaxAge::FIVE_MINUTES, 'expected' => 'max-age=300'],
            'Ten minutes'  => ['maxAge' => MaxAge::TEN_MINUTES, 'expected' => 'max-age=600'],
            'One hour'     => ['maxAge' => MaxAge::ONE_HOUR, 'expected' => 'max-age=3600'],
            'One day'      => ['maxAge' => MaxAge::ONE_DAY, 'expected' => 'max-age=86400'],
            'One week'     => ['maxAge' => MaxAge::ONE_WEEK, 'expected' => 'max-age=604800'],
            'Thirty days'  => ['maxAge' => MaxAge::THIRTY_DAYS, 'expected' => 'max-age=2592000'],
            'One year'     => ['maxAge' => MaxAge::ONE_YEAR, 'expected' => 'max-age=31536000']
        ];
    }
}
