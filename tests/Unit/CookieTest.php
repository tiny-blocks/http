<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\Exceptions\CookieDomainIsInvalid;
use TinyBlocks\Http\Exceptions\CookieNameIsInvalid;
use TinyBlocks\Http\Exceptions\CookiePathIsInvalid;
use TinyBlocks\Http\Exceptions\CookieValueIsInvalid;
use TinyBlocks\Http\SameSite;
use TinyBlocks\Time\Exceptions\InvalidInstant;

final class CookieTest extends TestCase
{
    #[DataProvider('invalidNameProvider')]
    public function testCreateWhenInvalidNameGivenThenThrows(string $name): void
    {
        /** @Given an invalid cookie name */

        /** @Then it throws CookieNameIsInvalid */
        $this->expectException(InvalidArgumentException::class);

        /** @When Cookie::create is called with that name */
        Cookie::create(name: $name, value: 'value');
    }

    public function testExpireWhenInvalidNameGivenThenThrows(): void
    {
        /** @Then an exception indicating the name is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cookie name <bad name> is invalid');

        /** @When expiring a cookie with an invalid name */
        Cookie::expire(name: 'bad name');
    }

    #[DataProvider('invalidValueProvider')]
    public function testCreateWhenInvalidValueGivenThenThrows(string $value): void
    {
        /** @Given an invalid cookie value */

        /** @Then it throws CookieValueIsInvalid */
        $this->expectException(InvalidArgumentException::class);

        /** @When Cookie::create is called with that value */
        Cookie::create(name: 'session', value: $value);
    }

    #[DataProvider('invalidPathProvider')]
    public function testWithPathWhenInvalidPathGivenThenThrows(string $path): void
    {
        /** @Given a valid cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @Then an exception indicating the path is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is invalid');

        /** @When setting the path to an invalid value */
        $cookie->withPath(path: $path);
    }

    public function testSecureWhenInvokedThenLeavesBaseUntouched(): void
    {
        /** @Given a base cookie without the secure flag */
        $base = Cookie::create(name: 'session', value: 'abc');

        /** @When the secure flag is applied */
        $secured = $base->secure();

        /** @Then the base instance remains unchanged */
        self::assertSame(['Set-Cookie' => ['session=abc']], $base->toArray());

        /** @And the derived cookie is a separate instance from the base */
        self::assertNotSame($base, $secured);
    }

    public function testCreateWhenEmptyValueGivenThenRendersEmpty(): void
    {
        /** @Given an empty value */
        $cookie = Cookie::create(name: 'session', value: '');

        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then the value is rendered as empty */
        self::assertSame(['Set-Cookie' => ['session=']], $actual);
    }

    #[DataProvider('invalidDomainProvider')]
    public function testWithDomainWhenInvalidDomainGivenThenThrows(string $domain): void
    {
        /** @Given a valid cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @Then an exception indicating the domain is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is invalid');

        /** @When setting the domain to an invalid value */
        $cookie->withDomain(domain: $domain);
    }

    public function testPartitionedWhenInvokedThenLeavesBaseUntouched(): void
    {
        /** @Given a cookie without the Secure flag */
        $base = Cookie::create(name: 'session', value: 'abc');

        /** @When the cookie is partitioned */
        $base->partitioned();

        /** @Then the original cookie carries neither Secure nor Partitioned */
        self::assertSame(['Set-Cookie' => ['session=abc']], $base->toArray());
    }

    public function testWithMaxAgeWhenSecondsAreNegativeThenWritesZero(): void
    {
        /** @Given a cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @When it is given a lifetime that is already over */
        $updated = $cookie->withMaxAge(seconds: -5);

        /** @Then the lifetime is zero, because the grammar has no negative one */
        self::assertSame(['Set-Cookie' => ['session=abc; Max-Age=0']], $updated->toArray());
    }

    public function testWithPathWhenNameHasAPrefixThenTheGivenPathWins(): void
    {
        /** @Given a cookie bound to its host */
        $cookie = Cookie::create(name: '__Host-session', value: 'abc');

        /** @When another path is given */
        $moved = $cookie->withPath(path: '/account');

        /** @Then the cookie carries the given path */
        self::assertSame(['Set-Cookie' => ['__Host-session=abc; Path=/account; Secure']], $moved->toArray());
    }

    public function testWithValueWhenForbiddenCharacterGivenThenThrows(): void
    {
        /** @Given a valid cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @Then an exception indicating the value is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cookie value is invalid');

        /** @When the value is replaced with one containing forbidden characters */
        $cookie->withValue(value: 'has;semicolon');
    }

    public function testSecureWhenInvokedThenReturnsNewInstanceWithFlag(): void
    {
        /** @Given a base cookie without the secure flag */
        $base = Cookie::create(name: 'session', value: 'abc');

        /** @When the secure flag is applied */
        $secured = $base->secure();

        /** @Then the new instance has the secure flag applied */
        self::assertSame(['Set-Cookie' => ['session=abc; Secure']], $secured->toArray());
    }

    public function testWithValueWhenInvokedThenLeavesOriginalUntouched(): void
    {
        /** @Given a cookie with an initial value */
        $original = Cookie::create(name: 'session', value: 'initial');

        /** @When a new value is assigned */
        $original->withValue(value: 'rotated');

        /** @Then the original instance remains unchanged */
        self::assertSame(['Set-Cookie' => ['session=initial']], $original->toArray());
    }

    public function testExpiredWhenInvokedThenLeavesTheOriginalUntouched(): void
    {
        /** @Given a cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @When its deletion is built from it */
        $cookie->expired();

        /** @Then the cookie keeps its value */
        self::assertSame(['Set-Cookie' => ['session=abc']], $cookie->toArray());
    }

    public function testWithExpiresWhenOtherAttributesExistThenKeepsThem(): void
    {
        /** @Given a cookie with a path */
        $cookie = Cookie::create(name: 'session', value: 'abc')->withPath(path: '/account');

        /** @When Expires is set */
        $updated = $cookie->withExpires(expires: new DateTimeImmutable('2030-01-15 12:00:00 UTC'));

        /** @Then the path is still there */
        $expected = 'session=abc; Expires=Tue, 15 Jan 2030 12:00:00 GMT; Path=/account';
        self::assertSame(['Set-Cookie' => [$expected]], $updated->toArray());
    }

    public function testWithExpiresWhenTheYearHasFiveDigitsThenThrowsInvalidInstant(): void
    {
        /** @Given a cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @Then a date no browser reads is refused */
        $this->expectException(InvalidInstant::class);

        /** @When Expires is set to a year past 9999 */
        $cookie->withExpires(expires: new DateTimeImmutable('@253402300800'));
    }

    public function testCreateWhenInvalidNameGivenThenCookieNameIsInvalid(): void
    {
        /** @Given a name with a space */
        $name = 'session id';

        /** @Then the refusal is a public exception of the library */
        $this->expectException(CookieNameIsInvalid::class);

        /** @When a cookie is created with it */
        Cookie::create(name: $name, value: 'abc');
    }

    #[DataProvider('prefixedCookieProvider')]
    public function testCreateWhenNameHasAPrefixThenCarriesWhatItRequires(string $name, string $expected): void
    {
        /** @Given a name that browsers may only accept with certain attributes */

        /** @When a cookie is created with it */
        $cookie = Cookie::create(name: $name, value: 'abc');

        /** @Then the cookie carries those attributes */
        self::assertSame(['Set-Cookie' => [$expected]], $cookie->toArray());
    }

    public function testExpireWhenNameHasAPrefixThenCarriesWhatItRequires(): void
    {
        /** @Given the name of a cookie bound to its host */
        $name = '__Host-session';

        /** @When the cookie is expired */
        $cookie = Cookie::expire(name: $name);

        /** @Then the browser accepts the deletion */
        $expected = '__Host-session=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/; Secure';
        self::assertSame(['Set-Cookie' => [$expected]], $cookie->toArray());
    }

    public function testCreateWhenForbiddenCharacterInValueGivenThenThrows(): void
    {
        /** @Then an exception indicating the value is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);

        /** @When creating a cookie with the invalid value */
        Cookie::create(name: 'session', value: 'abc;def');
    }

    public function testExpiredWhenInvokedThenKeepsWhatIdentifiesTheCookie(): void
    {
        /** @Given a cookie built as it was created, with a lifetime */
        $cookie = Cookie::create(name: 'session', value: 'abc')
            ->httpOnly()
            ->withPath(path: '/account')
            ->withDomain(domain: 'example.com')
            ->withMaxAge(seconds: 3600)
            ->partitioned()
            ->withSameSite(sameSite: SameSite::NONE);

        /** @When its deletion is built from it */
        $expired = $cookie->expired();

        /** @Then only the value and the lifetime change */
        $expected = 'session=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/account; Domain=example.com; '
            . 'Secure; HttpOnly; SameSite=None; Partitioned';
        self::assertSame(['Set-Cookie' => [$expected]], $expired->toArray());
    }

    public function testCreateWhenInvalidValueGivenThenCookieValueIsInvalid(): void
    {
        /** @Given a value with a space */
        $value = 'abc def';

        /** @Then the refusal is a public exception of the library */
        $this->expectException(CookieValueIsInvalid::class);

        /** @When a cookie is created with it */
        Cookie::create(name: 'session', value: $value);
    }

    public function testWithPathWhenInvalidPathGivenThenCookiePathIsInvalid(): void
    {
        /** @Given a cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @Then the refusal is a public exception of the library */
        $this->expectException(CookiePathIsInvalid::class);

        /** @When an invalid path is given */
        $cookie->withPath(path: '/a;b');
    }

    public function testPartitionedWhenInvokedThenAutomaticallyEnablesSecure(): void
    {
        /** @Given a cookie without the Secure flag */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @When the cookie is partitioned */
        $updated = $cookie->partitioned();

        /** @Then both Secure and Partitioned are present */
        self::assertSame(['Set-Cookie' => ['session=abc; Secure; Partitioned']], $updated->toArray());
    }

    public function testCreateWhenNameAndValueGivenThenSerializesNameValuePair(): void
    {
        /** @Given a cookie name and value */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then the header contains only the name and value */
        self::assertSame(['Set-Cookie' => ['session=abc']], $actual);
    }

    public function testWithExpiresWhenNonUtcDateGivenThenRendersInUtcRfcFormat(): void
    {
        /** @Given an expiration in a non-UTC timezone */
        $cookie = Cookie::create(name: 'session', value: 'abc')->withExpires(
            expires: new DateTimeImmutable('2030-01-15 12:00:00', new DateTimeZone('America/Sao_Paulo'))
        );

        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then the Expires attribute is converted to UTC and formatted per RFC 7231 */
        self::assertSame(
            ['Set-Cookie' => ['session=abc; Expires=Tue, 15 Jan 2030 15:00:00 GMT']],
            $actual
        );
    }

    public function testWithSameSiteWhenNoneGivenThenAutomaticallyEnablesSecure(): void
    {
        /** @Given a cookie without the Secure flag */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @When SameSite=None is set */
        $updated = $cookie->withSameSite(sameSite: SameSite::NONE);

        /** @Then both Secure and SameSite=None are present */
        self::assertSame(['Set-Cookie' => ['session=abc; Secure; SameSite=None']], $updated->toArray());
    }

    #[DataProvider('partitionedCookieProvider')]
    public function testPartitionedWhenCombinedInAnyOrderThenSecureIsEmittedOnce(Cookie $cookie, string $expected): void
    {
        /** @Given a partitioned cookie combined with another attribute, before or after it */
        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then Secure appears exactly once, in the same position */
        self::assertSame(['Set-Cookie' => [$expected]], $actual);
    }

    public function testWithDomainWhenInvalidDomainGivenThenCookieDomainIsInvalid(): void
    {
        /** @Given a cookie */
        $cookie = Cookie::create(name: 'session', value: 'abc');

        /** @Then the refusal is a public exception of the library */
        $this->expectException(CookieDomainIsInvalid::class);

        /** @When an invalid domain is given */
        $cookie->withDomain(domain: 'example .com');
    }

    public function testWithValueWhenInvokedThenReturnsNewInstanceWithReplacedValue(): void
    {
        /** @Given a cookie with an initial value */
        $original = Cookie::create(name: 'session', value: 'initial');

        /** @When a new value is assigned */
        $rotated = $original->withValue(value: 'rotated');

        /** @Then the new instance carries the replaced value */
        self::assertSame(['Set-Cookie' => ['session=rotated']], $rotated->toArray());
    }

    public function testCreateWhenAllAttributesAppliedThenSerializesInCanonicalOrder(): void
    {
        /** @Given a cookie composed with every supported attribute */
        $cookie = Cookie::create(name: 'refresh_token', value: 'opaque-value')
            ->secure()
            ->httpOnly()
            ->withPath(path: '/v1/sessions')
            ->withDomain(domain: 'api.example.com')
            ->withMaxAge(seconds: 604800)
            ->partitioned()
            ->withSameSite(sameSite: SameSite::STRICT);

        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then the header includes every attribute in the canonical order */
        $expected = 'refresh_token=opaque-value; Max-Age=604800; Path=/v1/sessions; '
            . 'Domain=api.example.com; Secure; HttpOnly; SameSite=Strict; Partitioned';
        self::assertSame(['Set-Cookie' => [$expected]], $actual);
    }

    public function testWithMaxAgeWhenInvokedAfterWithExpiresThenOnlyMaxAgeIsEmitted(): void
    {
        /** @Given a cookie with an Expires attribute */
        $cookie = Cookie::create(name: 'session', value: 'abc')
            ->withExpires(expires: new DateTimeImmutable('2030-01-15 12:00:00 UTC'));

        /** @When Max-Age is set afterward */
        $updated = $cookie->withMaxAge(seconds: 3600);

        /** @Then only Max-Age is emitted; Expires is cleared */
        self::assertSame(['Set-Cookie' => ['session=abc; Max-Age=3600']], $updated->toArray());
    }

    public function testExpireWhenInvokedThenEmitsEmptyValueMaxAgeZeroAndExpiresEpoch(): void
    {
        /** @Given a cookie deletion bound to the path used when the cookie was issued */
        $cookie = Cookie::expire(name: 'refresh_token')->withPath(path: '/v1/sessions');

        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then the header instructs the browser to discard the cookie via both Max-Age and Expires */
        $expected = 'refresh_token=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/v1/sessions';
        self::assertSame(['Set-Cookie' => [$expected]], $actual);
    }

    public function testWithExpiresWhenInvokedAfterWithMaxAgeThenOnlyExpiresIsEmitted(): void
    {
        /** @Given a cookie with a Max-Age attribute */
        $cookie = Cookie::create(name: 'session', value: 'abc')->withMaxAge(seconds: 3600);

        /** @When Expires is set afterward */
        $updated = $cookie->withExpires(expires: new DateTimeImmutable('2030-01-15 12:00:00 UTC'));

        /** @Then only Expires is emitted; Max-Age is cleared */
        self::assertSame(['Set-Cookie' => ['session=abc; Expires=Tue, 15 Jan 2030 12:00:00 GMT']], $updated->toArray());
    }

    public function testWithSameSiteWhenNoneGivenOnAlreadySecureCookieThenSerializesBothAttributes(): void
    {
        /** @Given a cookie with SameSite=None combined with Secure */
        $cookie = Cookie::create(name: 'session', value: 'abc')
            ->secure()
            ->withSameSite(sameSite: SameSite::NONE);

        /** @When the header is serialized */
        $actual = $cookie->toArray();

        /** @Then both attributes are present */
        self::assertSame(['Set-Cookie' => ['session=abc; Secure; SameSite=None']], $actual);
    }

    public static function invalidNameProvider(): array
    {
        return [
            'Empty name'                  => [''],
            'Name with space'             => ['session id'],
            'Name with semicolon'         => ['session;'],
            'Name with equals'            => ['session=value'],
            'Name with control character' => ["session\x00"],
            'Name with comma'             => ['session,id'],
            'Name with double quote'      => ['session"'],
            'Name with brackets'          => ['session[]']
        ];
    }

    public static function invalidPathProvider(): array
    {
        return [
            'Path with semicolon'    => ['/api;evil'],
            'Path with comma'        => ['/api,evil'],
            'Path with control char' => ["/api\x00evil"]
        ];
    }

    public static function invalidValueProvider(): array
    {
        return [
            'Value with space'             => ['abc def'],
            'Value with tab'               => ["abc\tdef"],
            'Value with semicolon'         => ['abc;def'],
            'Value with comma'             => ['abc,def'],
            'Value with double quote'      => ['abc"def'],
            'Value with backslash'         => ['abc\\def'],
            'Value with control character' => ["abc\x00def"]
        ];
    }

    public static function invalidDomainProvider(): array
    {
        return [
            'Domain with space'        => ['example .com'],
            'Domain with tab'          => ["example\tcom"],
            'Domain with semicolon'    => ['example.com;evil'],
            'Domain with comma'        => ['example.com,evil'],
            'Domain with double quote' => ['"example.com"'],
            'Domain with backslash'    => ['example\\com'],
            'Domain with control char' => ["example\x00.com"]
        ];
    }

    public static function prefixedCookieProvider(): array
    {
        return [
            'Host prefix'              => ['__Host-session', '__Host-session=abc; Path=/; Secure'],
            'Secure prefix'            => ['__Secure-session', '__Secure-session=abc; Secure'],
            'Prefix in another casing' => ['__hOST-session', '__hOST-session=abc; Path=/; Secure'],
            'Prefix without its dash'  => ['__Host', '__Host=abc'],
            'Prefix inside the name'   => ['my__Host-session', 'my__Host-session=abc']
        ];
    }

    public static function partitionedCookieProvider(): array
    {
        $cookie = Cookie::create(name: 'session', value: 'abc');

        return [
            'Secure before'        => [
                $cookie->secure()->partitioned(),
                'session=abc; Secure; Partitioned'
            ],
            'Secure after'         => [
                $cookie->partitioned()->secure(),
                'session=abc; Secure; Partitioned'
            ],
            'SameSite=Lax before'  => [
                $cookie->withSameSite(sameSite: SameSite::LAX)->partitioned(),
                'session=abc; Secure; SameSite=Lax; Partitioned'
            ],
            'SameSite=Lax after'   => [
                $cookie->partitioned()->withSameSite(sameSite: SameSite::LAX),
                'session=abc; Secure; SameSite=Lax; Partitioned'
            ],
            'SameSite=None before' => [
                $cookie->withSameSite(sameSite: SameSite::NONE)->partitioned(),
                'session=abc; Secure; SameSite=None; Partitioned'
            ],
            'SameSite=None after'  => [
                $cookie->partitioned()->withSameSite(sameSite: SameSite::NONE),
                'session=abc; Secure; SameSite=None; Partitioned'
            ],
            'Expired cookie'       => [
                Cookie::expire(name: 'session')->partitioned(),
                'session=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Secure; Partitioned'
            ]
        ];
    }
}
