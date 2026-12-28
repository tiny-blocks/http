<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Server;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Test\TinyBlocks\Http\Models\Reference;
use Test\TinyBlocks\Http\Unit\RawHeader;
use TinyBlocks\Http\CacheControl;
use TinyBlocks\Http\Charset;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Exceptions\HeaderIsConnectionSpecific;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;
use TinyBlocks\Http\MaxAge;
use TinyBlocks\Http\ResponseCacheDirectives;
use TinyBlocks\Http\Server\Response;
use TinyBlocks\Http\UserAgent;

final class HeadersTest extends TestCase
{
    public function testWithoutHeaderWhenAbsentThenIsNoOp(): void
    {
        /** @Given an HTTP response without the target header */
        $response = Response::noContent(ContentType::applicationJson(charset: Charset::UTF_8));

        /** @When the missing header is requested to be removed */
        $actual = $response->withoutHeader('X-Trace');

        /** @Then the headers remain unchanged */
        self::assertSame(['Content-Type' => ['application/json; charset=utf-8']], $actual->getHeaders());
    }

    #[DataProvider('cacheDirectiveProvider')]
    public function testOkWhenACacheDirectiveGivenThenWritesIt(Closure $create, string $value): void
    {
        /** @Given a cache directive */
        $directive = $create();

        /** @When a response is created with it, without a wrapper */
        $response = Response::ok([], $directive);

        /** @Then it is the Cache-Control header */
        self::assertSame([$value], $response->getHeader('Cache-Control'));
    }

    public function testWithHeaderWhenHeaderAbsentThenCreatesIt(): void
    {
        /** @Given an HTTP response without the target header */
        $response = Response::noContent();

        /** @When the header is replaced (i.e., set) */
        $actual = $response->withHeader('X-Trace', 'value');

        /** @Then the header is created with the given value */
        self::assertSame(['value'], $actual->getHeader('X-Trace'));
    }

    public function testOkWhenHeadersDifferOnlyInCaseThenMergesThem(): void
    {
        /** @Given two headers whose names differ only in case */
        $headers = [
            new RawHeader(name: 'Content-Type', value: 'text/html'),
            new RawHeader(name: 'X-Trace', value: 'abc'),
            new RawHeader(name: 'x-trace', value: 'def')
        ];

        /** @When a response is created with them */
        $response = Response::ok('<p>Hydra</p>', ...$headers);

        /** @Then they are one header under the name given first */
        self::assertSame(
            ['Content-Type' => ['text/html'], 'X-Trace' => ['abc', 'def']],
            $response->getHeaders()
        );
    }

    #[DataProvider('writtenValueProvider')]
    public function testWithHeaderWhenValueHasATextFormThenWritesIt(mixed $value, array $expected): void
    {
        /** @Given a value that is not a plain text */

        /** @When it is given to a header */
        $response = Response::noContent()->withHeader('X-Trace', $value);

        /** @Then its text is written */
        self::assertSame(['X-Trace' => $expected], $response->getHeaders());
    }

    public function testNoContentWhenInvokedThenCarriesNoContentType(): void
    {
        /** @When a no-content response is created */
        $response = Response::noContent();

        /** @Then no Content-Type is announced, because there is no payload for it to describe */
        self::assertFalse($response->hasHeader('Content-Type'));
        self::assertSame([], $response->getHeaders());
    }

    public function testNoContentWhenNameIsNumericThenKeepsTheHeader(): void
    {
        /** @Given a header whose name is a number */
        $header = new RawHeader(name: '123', value: 'x');

        /** @When a response is created with it */
        $response = Response::noContent($header);

        /** @Then the header is carried */
        self::assertSame('x', $response->getHeaderLine('123'));
    }

    public function testOkWhenContentTypeGivenTwiceThenTheLastOneWins(): void
    {
        /** @Given a media type */
        $contentType = ContentType::applicationJson();

        /** @And another one under a name with another casing */
        $override = new RawHeader(name: 'content-type', value: 'text/html');

        /** @When a response is created with both */
        $response = Response::ok('<p>Hydra</p>', $contentType, $override);

        /** @Then only the last one is sent, because the header cannot repeat */
        self::assertSame(['Content-Type' => ['text/html']], $response->getHeaders());
    }

    public function testWithHeaderWhenTeCarriesOnlyTrailersThenKeepsIt(): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @When TE is set to trailers, in another case and padded, the only value HTTP/2 and HTTP/3 admit */
        $actual = $response->withHeader('te', ' Trailers ');

        /** @Then the value is kept as given */
        self::assertSame([' Trailers '], $actual->getHeader('TE'));
    }

    public function testGetHeaderWhenHeaderMissingThenReturnsEmptyArray(): void
    {
        /** @Given an HTTP response with no custom headers */
        $response = Response::noContent();

        /** @When we retrieve a missing header */
        $actual = $response->getHeader('Non-Existent-Header');

        /** @Then the header is returned as an empty array */
        self::assertSame([], $actual);
    }

    public function testWithAddedHeaderWhenValueIsRepeatedThenKeepsBoth(): void
    {
        /** @Given a response with a header */
        $response = Response::noContent()->withHeader('X-Trace', 'abc');

        /** @When the same value is added to it */
        $actual = $response->withAddedHeader('X-Trace', ['abc', 'def']);

        /** @Then every value is kept in order */
        self::assertSame(['abc', 'abc', 'def'], $actual->getHeader('X-Trace'));

        /** @And the original response is unchanged */
        self::assertSame(['abc'], $response->getHeader('X-Trace'));
    }

    public function testWithHeaderWhenTheListIsEmptyThenRemovesTheHeader(): void
    {
        /** @Given a response with a header */
        $response = Response::noContent()->withHeader('X-Trace', 'abc');

        /** @When the header is replaced by no value */
        $actual = $response->withHeader('X-Trace', []);

        /** @Then the header is gone */
        self::assertSame([], $actual->getHeaders());
    }

    public function testNoContentWhenContentTypeIsPdfThenHeaderReflectsIt(): void
    {
        /** @Given the Content-Type header set to application/pdf */
        $contentType = ContentType::applicationPdf();

        /** @When the response is created with the Content-Type */
        $actual = Response::noContent($contentType);

        /** @Then the response carries Content-Type: application/pdf */
        self::assertTrue($actual->hasHeader('Content-Type'));
        self::assertSame('application/pdf', $actual->getHeaderLine('Content-Type'));
    }

    public function testWithHeaderWhenSameHeaderSetTwiceThenLastValueWins(): void
    {
        /** @Given an HTTP response carrying no Content-Type */
        $response = Response::noContent();

        /** @When we add the 'Content-Type' header twice with different values */
        $actual = $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Type', 'application/json; charset=ISO-8859-1');

        /** @Then the response carries the latest 'Content-Type' value */
        self::assertSame('application/json; charset=ISO-8859-1', $actual->getHeaderLine('Content-Type'));

        /** @And only one Content-Type entry exists */
        self::assertSame(['Content-Type' => ['application/json; charset=ISO-8859-1']], $actual->getHeaders());
    }

    public function testNoContentWhenContentTypeIsHtmlThenHeaderReflectsIt(): void
    {
        /** @Given the Content-Type header set to text/html */
        $contentType = ContentType::textHtml();

        /** @When the response is created with the Content-Type */
        $actual = Response::noContent($contentType);

        /** @Then the response carries Content-Type: text/html */
        self::assertSame('text/html', $actual->getHeaderLine('Content-Type'));
    }

    public function testNoContentWhenContentTypeIsJsonThenHeaderReflectsIt(): void
    {
        /** @Given the Content-Type header set to application/json */
        $contentType = ContentType::applicationJson();

        /** @When the response is created with the Content-Type */
        $actual = Response::noContent($contentType);

        /** @Then the response carries Content-Type: application/json */
        self::assertSame('application/json', $actual->getHeaderLine('Content-Type'));
    }

    public function testWithAddedHeaderWhenValuesAreKeyedThenKeepsEveryOne(): void
    {
        /** @Given a response with values under keys */
        $response = Response::noContent()->withHeader('X-Trace', ['trace' => 'abc', 'span' => 'xyz']);

        /** @When a value under one of the keys is added */
        $actual = $response->withAddedHeader('X-Trace', ['trace' => 'def']);

        /** @Then the header lists all of them */
        self::assertSame(['abc', 'xyz', 'def'], $actual->getHeader('X-Trace'));
    }

    #[DataProvider('invalidHeaderNameProvider')]
    public function testWithHeaderWhenNameIsInvalidThenHeaderNameIsInvalid(string $name): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the name is rejected */
        $this->expectException(HeaderNameIsInvalid::class);

        /** @When a header is set under a name that is not an RFC 9110 token */
        $response->withHeader($name, 'value');
    }

    public function testWithHeaderWhenValueCarriesHorizontalTabThenKeepsIt(): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @When a header is set to a value carrying a horizontal tab, which RFC 9110 allows inside a value */
        $actual = $response->withHeader('X-Trace', "first\tsecond");

        /** @Then the value is kept as given */
        self::assertSame(["first\tsecond"], $actual->getHeader('X-Trace'));
    }

    #[DataProvider('invalidHeaderValueProvider')]
    public function testWithHeaderWhenValueIsInvalidThenHeaderValueIsInvalid(string $value): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the value is rejected */
        $this->expectException(HeaderValueIsInvalid::class);

        /** @When a header is set to a value carrying a forbidden control character */
        $response->withHeader('X-Trace', $value);
    }

    public function testWithoutHeaderWhenNameIsMixedCaseThenRemovesTheHeader(): void
    {
        /** @Given a response with a header */
        $response = Response::noContent()->withHeader('X-Trace', 'abc');

        /** @When the header is removed under the name it was set with */
        $actual = $response->withoutHeader('X-Trace');

        /** @Then it is gone */
        self::assertFalse($actual->hasHeader('X-Trace'));
    }

    public function testOkWhenNoContentTypeGivenThenCarriesDefaultContentType(): void
    {
        /** @When a response with a body is created without a media type */
        $actual = Response::ok(body: ['name' => 'Hydra']);

        /** @Then the default Content-Type still applies, because there is a payload to describe */
        self::assertSame(['Content-Type' => ['application/json; charset=utf-8']], $actual->getHeaders());
    }

    public function testWithoutHeaderWhenCaseMismatchedThenStillRemovesHeader(): void
    {
        /** @Given an HTTP response with a custom header */
        $response = Response::noContent()->withHeader('X-Trace', 'value');

        /** @When the header is removed using a differently cased name */
        $actual = $response->withoutHeader('x-trace');

        /** @Then the header is no longer present */
        self::assertFalse($actual->hasHeader('X-Trace'));
        self::assertSame([], $actual->getHeaders());
    }

    public function testWithHeaderWhenCaseMismatchedThenReplacesExistingHeader(): void
    {
        /** @Given an HTTP response with a custom header */
        $response = Response::noContent()->withHeader('X-Trace', 'first');

        /** @When the header is replaced using a differently cased name */
        $actual = $response->withHeader('x-trace', 'second');

        /** @Then the original casing is preserved and the value replaced */
        self::assertSame(['second'], $actual->getHeader('X-Trace'));
        self::assertSame(['X-Trace' => ['second']], $actual->getHeaders());
    }

    public function testNoContentWhenContentTypeIsPlainTextThenHeaderReflectsIt(): void
    {
        /** @Given the Content-Type header set to text/plain */
        $contentType = ContentType::textPlain();

        /** @When the response is created with the Content-Type */
        $actual = Response::noContent($contentType);

        /** @Then the response carries Content-Type: text/plain */
        self::assertSame('text/plain', $actual->getHeaderLine('Content-Type'));
    }

    #[DataProvider('invalidHeaderNameProvider')]
    public function testWithAddedHeaderWhenNameIsInvalidThenHeaderNameIsInvalid(string $name): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the name is rejected */
        $this->expectException(HeaderNameIsInvalid::class);

        /** @When a value is added under a name that is not an RFC 9110 token */
        $response->withAddedHeader($name, 'value');
    }

    public function testWithHeaderWhenChainedWithDistinctKeysThenBothArePresent(): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @When two distinct custom headers are added in a chain */
        $actual = $response
            ->withHeader('X-ID', '100')
            ->withHeader('X-NAME', 'Xpto');

        /** @Then both custom headers are present */
        self::assertSame(['X-ID' => ['100'], 'X-NAME' => ['Xpto']], $actual->getHeaders());
    }

    public function testNoContentWhenHeaderableEmitsStringValueThenWrapsItInList(): void
    {
        /** @Given a Headerable whose toArray() emits a string value (not a list) */
        $userAgent = UserAgent::from(product: 'MyApp', version: '1.2.3');

        /** @When a response is created with that header */
        $actual = Response::noContent($userAgent);

        /** @Then the header is preserved as a single-entry list */
        self::assertSame(['MyApp/1.2.3'], $actual->getHeader('User-Agent'));
    }

    #[DataProvider('valueWithoutTextProvider')]
    public function testWithHeaderWhenValueHasNoTextFormThenHeaderValueIsInvalid(mixed $value, string $type): void
    {
        /** @Given a value that has no text */
        $template = 'Header value of type <%s> is invalid. Give a string, a number, or a list of them.';

        /** @Then the exception names its type */
        $this->expectException(HeaderValueIsInvalid::class);
        $this->expectExceptionMessage(sprintf($template, $type));

        /** @When it is given to a header */
        Response::noContent()->withHeader('X-Trace', $value);
    }

    public function testNoContentWhenContentTypeGivenThenTheExplicitValueSurvives(): void
    {
        /** @Given a media type the caller chose for a bodiless response */
        $contentType = ContentType::applicationJson(charset: Charset::UTF_8);

        /** @When the response is created with it */
        $actual = Response::noContent($contentType);

        /** @Then the caller's value is carried, since dropping the default never drops an explicit header */
        self::assertSame(['Content-Type' => ['application/json; charset=utf-8']], $actual->getHeaders());
    }

    public function testNoContentWhenContentTypeIsOctetStreamThenHeaderReflectsIt(): void
    {
        /** @Given the Content-Type header set to application/octet-stream */
        $contentType = ContentType::applicationOctetStream();

        /** @When the response is created with the Content-Type */
        $actual = Response::noContent($contentType);

        /** @Then the response carries Content-Type: application/octet-stream */
        self::assertSame('application/octet-stream', $actual->getHeaderLine('Content-Type'));
    }

    #[DataProvider('invalidHeaderValueProvider')]
    public function testWithAddedHeaderWhenValueIsInvalidThenHeaderValueIsInvalid(string $value): void
    {
        /** @Given an HTTP response already carrying the header */
        $response = Response::noContent()->withHeader('X-Trace', 'first');

        /** @Then the value is rejected */
        $this->expectException(HeaderValueIsInvalid::class);

        /** @When a value carrying a forbidden control character is added to it */
        $response->withAddedHeader('X-Trace', $value);
    }

    public function testWithAddedHeaderWhenCaseMismatchedThenMatchesExistingHeader(): void
    {
        /** @Given an HTTP response with a custom header */
        $response = Response::noContent()->withHeader('X-Trace', 'first');

        /** @When a value is added using a differently cased name */
        $actual = $response->withAddedHeader('x-trace', 'second');

        /** @Then the value is appended preserving the original case of the header name */
        self::assertSame(['first', 'second'], $actual->getHeader('X-Trace'));
        self::assertSame(['X-Trace' => ['first', 'second']], $actual->getHeaders());
    }

    public function testWithAddedHeaderWhenHeaderAbsentThenCreatesItWithGivenValue(): void
    {
        /** @Given an HTTP response without the target header */
        $response = Response::noContent();

        /** @When a value is added for the absent header */
        $actual = $response->withAddedHeader('X-Trace', 'only-value');

        /** @Then the header is created carrying the given value */
        self::assertSame(['only-value'], $actual->getHeader('X-Trace'));
        self::assertSame(['X-Trace' => ['only-value']], $actual->getHeaders());
    }

    #[DataProvider('invalidHeaderNameProvider')]
    public function testNoContentWhenHeaderableNameIsInvalidThenHeaderNameIsInvalid(string $name): void
    {
        /** @Given a Headerable emitting a name that is not an RFC 9110 token */
        $header = new RawHeader(name: $name, value: 'value');

        /** @Then the name is rejected */
        $this->expectException(HeaderNameIsInvalid::class);

        /** @When a response is created with that header */
        Response::noContent($header);
    }

    public function testNoContentWhenContentTypeIsFormUrlEncodedThenHeaderReflectsIt(): void
    {
        /** @Given the Content-Type header set to application/x-www-form-urlencoded */
        $contentType = ContentType::applicationFormUrlencoded();

        /** @When the response is created with the Content-Type */
        $actual = Response::noContent($contentType);

        /** @Then the response carries Content-Type: application/x-www-form-urlencoded */
        self::assertSame('application/x-www-form-urlencoded', $actual->getHeaderLine('Content-Type'));
    }

    #[DataProvider('invalidHeaderValueProvider')]
    public function testNoContentWhenHeaderableValueIsInvalidThenHeaderValueIsInvalid(string $value): void
    {
        /** @Given a Headerable emitting a value carrying a forbidden control character */
        $header = new RawHeader(name: 'X-Trace', value: $value);

        /** @Then the value is rejected */
        $this->expectException(HeaderValueIsInvalid::class);

        /** @When a response is created with that header */
        Response::noContent($header);
    }

    public function testWithHeaderWhenListCarriesInvalidValueThenHeaderValueIsInvalid(): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the list is rejected */
        $this->expectException(HeaderValueIsInvalid::class);

        /** @When a header is set to a list whose second value ends in a line feed */
        $response->withHeader('X-Trace', ['first', "second\n"]);
    }

    public function testNoContentWhenMultipleHeaderablesGivenThenCacheControlIsPresent(): void
    {
        /** @Given a Cache-Control header */
        $cacheControl = CacheControl::fromResponseDirectives(ResponseCacheDirectives::noStore());

        /** @And a Content-Type header */
        $contentType = ContentType::textPlain();

        /** @When a response is created with both */
        $actual = Response::noContent($cacheControl, $contentType);

        /** @Then the Cache-Control header is present */
        self::assertSame(['no-store'], $actual->getHeader('Cache-Control'));
    }

    public function testNoContentWhenMultipleHeaderablesGivenThenContentTypeIsPreserved(): void
    {
        /** @Given a Cache-Control header */
        $cacheControl = CacheControl::fromResponseDirectives(ResponseCacheDirectives::noStore());

        /** @And a Content-Type header */
        $contentType = ContentType::textPlain();

        /** @When a response is created with both */
        $actual = Response::noContent($cacheControl, $contentType);

        /** @Then the Content-Type header is the one the caller passed */
        self::assertSame(['text/plain'], $actual->getHeader('Content-Type'));
    }

    public function testWithAddedHeaderWhenDistinctValueGivenThenAppendsToExistingHeader(): void
    {
        /** @Given an HTTP response with a custom header */
        $response = Response::noContent()->withHeader('X-Trace', 'first');

        /** @When a distinct value is added to the same header */
        $actual = $response->withAddedHeader('X-Trace', 'second');

        /** @Then both values are preserved in the original order */
        self::assertSame('first, second', $actual->getHeaderLine('X-Trace'));
        self::assertSame(['first', 'second'], $actual->getHeader('X-Trace'));
    }

    public function testNoContentWhenCacheControlWithEveryDirectiveGivenThenHeaderRendersAll(): void
    {
        /** @Given a Cache-Control header with multiple directives */
        $cacheControl = CacheControl::fromResponseDirectives(
            ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: 10000),
            ResponseCacheDirectives::noCache(),
            ResponseCacheDirectives::noStore(),
            ResponseCacheDirectives::noTransform(),
            ResponseCacheDirectives::staleIfError(),
            ResponseCacheDirectives::mustRevalidate(),
            ResponseCacheDirectives::proxyRevalidate(),
            ResponseCacheDirectives::staleIfErrorFor(seconds: 1200)
        );

        /** @When we create an HTTP response with no content, using the Cache-Control header */
        $actual = Response::noContent($cacheControl);

        /** @Then the response includes the Cache-Control header */
        self::assertTrue($actual->hasHeader('Cache-Control'));

        /** @And the Cache-Control header lists every directive */
        $expected = 'max-age=10000, no-cache, no-store, no-transform, stale-if-error, '
            . 'must-revalidate, proxy-revalidate, stale-if-error=1200';

        self::assertSame($expected, $actual->getHeaderLine('Cache-Control'));
        self::assertSame([$expected], $actual->getHeader('Cache-Control'));

        /** @And nothing sits beside it, because a bodiless response invents no media type of its own */
        self::assertSame($cacheControl->toArray(), $actual->getHeaders());
    }

    #[DataProvider('connectionSpecificHeaderProvider')]
    public function testWithHeaderWhenHeaderIsConnectionSpecificThenHeaderIsConnectionSpecific(
        string $name,
        string $value
    ): void {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the header is rejected */
        $this->expectException(HeaderIsConnectionSpecific::class);

        /** @When a connection-specific header is set */
        $response->withHeader($name, $value);
    }

    #[DataProvider('connectionSpecificHeaderProvider')]
    public function testNoContentWhenHeaderableIsConnectionSpecificThenHeaderIsConnectionSpecific(
        string $name,
        string $value
    ): void {
        /** @Given a Headerable emitting a connection-specific header */
        $header = new RawHeader(name: $name, value: $value);

        /** @Then the header is rejected */
        $this->expectException(HeaderIsConnectionSpecific::class);

        /** @When a response is created with that header */
        Response::noContent($header);
    }

    public function testWithHeaderWhenTeListMixesTrailersWithACodingThenHeaderIsConnectionSpecific(): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the header is rejected, naming it and the rules that forbid it */
        $this->expectException(HeaderIsConnectionSpecific::class);
        $this->expectExceptionMessage('Header <TE> is connection-specific and must not be set on a response.');

        /** @When TE is set to a list holding trailers and a transfer coding */
        $response->withHeader('TE', ['trailers', 'gzip']);
    }

    #[DataProvider('connectionSpecificHeaderProvider')]
    public function testWithAddedHeaderWhenHeaderIsConnectionSpecificThenHeaderIsConnectionSpecific(
        string $name,
        string $value
    ): void {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then the header is rejected */
        $this->expectException(HeaderIsConnectionSpecific::class);

        /** @When a value is added under a connection-specific header */
        $response->withAddedHeader($name, $value);
    }

    public static function writtenValueProvider(): array
    {
        return [
            'an integer'                => ['value' => 42, 'expected' => ['42']],
            'a float'                   => ['value' => 1.5, 'expected' => ['1.5']],
            'a list with an integer'    => ['value' => ['a', 1], 'expected' => ['a', '1']],
            'an object that has a text' => ['value' => new Reference(code: 'abc'), 'expected' => ['abc']]
        ];
    }

    public static function cacheDirectiveProvider(): array
    {
        return [
            'public'                    => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::public(),
                'public'
            ],
            'private'                   => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::private(),
                'private'
            ],
            'immutable'                 => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::immutable(),
                'immutable'
            ],
            's-maxage'                  => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::sharedMaxAge(seconds: MaxAge::ONE_DAY),
                's-maxage=86400'
            ],
            'stale-while-revalidate'    => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::staleWhileRevalidateFor(seconds: 30),
                'stale-while-revalidate=30'
            ],
            'max-age already over'      => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: -1),
                'max-age=0'
            ],
            'stale-if-error in no time' => [
                static fn(): ResponseCacheDirectives => ResponseCacheDirectives::staleIfErrorFor(seconds: -1),
                'stale-if-error=0'
            ]
        ];
    }

    public static function valueWithoutTextProvider(): array
    {
        return [
            'null'          => ['value' => null, 'type' => 'null'],
            'an object'     => ['value' => new stdClass(), 'type' => 'stdClass'],
            'a nested list' => ['value' => [['abc']], 'type' => 'array']
        ];
    }

    public static function invalidHeaderNameProvider(): array
    {
        return [
            'Empty name'          => [''],
            'Name with space'     => ['X Trace'],
            'Name with colon'     => ['X-Trace:'],
            'Name ending in LF'   => ["X-Trace\n"],
            'Name ending in CRLF' => ["X-Trace\r\n"],
            'Name with null byte' => ["X-Trace\x00"]
        ];
    }

    public static function invalidHeaderValueProvider(): array
    {
        return [
            'Value with CR'        => ["first\rsecond"],
            'CRLF injection'       => ["first\r\nX-Injected: yes"],
            'Value ending in LF'   => ["first\n"],
            'Value with null byte' => ["first\x00"]
        ];
    }

    public static function connectionSpecificHeaderProvider(): array
    {
        return [
            'Connection'                => ['name' => 'Connection', 'value' => 'close'],
            'Keep-Alive'                => ['name' => 'Keep-Alive', 'value' => 'timeout=5'],
            'Proxy-Connection in upper' => ['name' => 'PROXY-CONNECTION', 'value' => 'keep-alive'],
            'Transfer-Encoding'         => ['name' => 'Transfer-Encoding', 'value' => 'chunked'],
            'Upgrade in lower case'     => ['name' => 'upgrade', 'value' => 'h2c'],
            'TE with a coding'          => ['name' => 'TE', 'value' => 'gzip'],
            'TE with trailers and more' => ['name' => 'te', 'value' => 'trailers, deflate']
        ];
    }
}
