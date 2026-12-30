<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client;

use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Test\TinyBlocks\Http\Models\Color;
use Test\TinyBlocks\Http\Models\Draft;
use Test\TinyBlocks\Http\Models\Dragon;
use Test\TinyBlocks\Http\Models\Fee;
use Test\TinyBlocks\Http\Models\Receipt;
use Test\TinyBlocks\Http\Models\Reference;
use Test\TinyBlocks\Http\Models\Status;
use TinyBlocks\Http\CacheControl;
use TinyBlocks\Http\Charset;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotEncodable;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Method;
use TinyBlocks\Http\ResponseCacheDirectives;
use TinyBlocks\Time\Instant;

final class RequestTest extends TestCase
{
    public function testForWhenNullBodyGivenThenCarriesNoBody(): void
    {
        /** @When creating a request with an explicit null body */
        $request = Request::for(method: Method::GET, url: '/dragons');

        /** @Then the body is null */
        self::assertNull($request->body());
    }

    #[DataProvider('bodyShortcutNullBodyCases')]
    public function testBodyShortcutWhenBodyOmittedThenBodyIsNull(Closure $factory): void
    {
        /** @Given a shortcut that accepts a body */

        /** @When the factory is called without a body */
        $request = $factory();

        /** @Then the body is null */
        self::assertNull($request->body());
    }

    #[DataProvider('noBodyShortcutCases')]
    public function testBodylessShortcutWhenInvokedThenBodyIsNull(Closure $factory): void
    {
        /** @Given a shortcut that does not accept a body */

        /** @When the factory is called */
        $request = $factory();

        /** @Then the body is null */
        self::assertNull($request->body());
    }

    public function testWithoutHeaderWhenHeaderGivenThenRemovesIt(): void
    {
        /** @Given a request with two headers */
        $request = Request::get(
            url: '/dragons',
            headers: Headers::fromArray(entries: ['Content-Type' => 'text/plain', 'X-Trace-Id' => 'abc-123'])
        );

        /** @When one of them is removed, in another casing */
        $updated = $request->withoutHeader(name: 'content-type');

        /** @Then only the other one is left */
        self::assertSame(['X-Trace-Id' => 'abc-123'], $updated->headers()->toArray());

        /** @And the original request keeps both */
        self::assertTrue($request->headers()->has('Content-Type'));
    }

    #[DataProvider('forms')]
    public function testWithFormBodyWhenFieldsGivenThenEncodesThem(array $fields, string $expected): void
    {
        /** @Given a request without a body */
        $request = Request::post(url: '/oauth/token');

        /** @When a form is set */
        $updated = $request->withFormBody(fields: $fields);

        /** @Then the body is encoded as a form */
        self::assertSame($expected, $updated->encodedBody());

        /** @And the fields are still exposed as they were given */
        self::assertSame($fields, $updated->body());
    }

    #[DataProvider('jsonBodies')]
    public function testEncodedBodyWhenNoFormGivenThenEncodesAsJson(?array $body, ?string $expected): void
    {
        /** @Given a request built with a form Content-Type set by hand */
        $request = Request::post(
            url: '/v1/orders',
            body: $body,
            headers: Headers::from(ContentType::applicationFormUrlencoded())
        );

        /** @When the encoded body is asked for */
        $encoded = $request->encodedBody();

        /** @Then the header does not change the encoding */
        self::assertSame($expected, $encoded);
    }

    public function testWithHeaderWhenNewNameGivenThenAppendsHeader(): void
    {
        /** @Given a request with no custom headers */
        $request = Request::get(url: '/dragons');

        /** @When adding a new header */
        $updated = $request->withHeader(name: 'X-Trace-Id', value: 'abc-123');

        /** @Then the new header is present on the updated instance */
        self::assertSame('abc-123', $updated->headers()->get('X-Trace-Id'));

        /** @And the original instance is unchanged */
        self::assertNull($request->headers()->get('X-Trace-Id'));
    }

    public function testForWhenMultipleHeadersGivenThenMergesEntries(): void
    {
        /** @Given a Content-Type header with charset */
        $contentType = ContentType::applicationJson(charset: Charset::UTF_8);

        /** @And another Content-Type header without charset */
        $accept = ContentType::applicationJson();

        /** @When creating a request with both headers merged */
        $request = Request::for(
            method: Method::POST,
            url: '/dragons',
            headers: Headers::from($contentType, $accept)
        );

        /** @Then the merged headers contain Content-Type */
        self::assertTrue($request->headers()->has('Content-Type'));
    }

    public function testHeadersGetWhenMissingKeyGivenThenReturnsNull(): void
    {
        /** @Given a request with no headers */
        $request = Request::get(url: '/dragons');

        /** @When looking up a non-existent header */
        /** @Then null is returned */
        self::assertNull($request->headers()->get('X-Missing'));
    }

    #[DataProvider('shortcutMethodCases')]
    public function testShortcutWhenInvokedThenMethodMatchesExpected(Method $expected, Closure $factory): void
    {
        /** @Given a shortcut factory for a specific HTTP method */

        /** @When the factory is called */
        $request = $factory();

        /** @Then the method matches the expected enum case */
        self::assertSame($expected, $request->method());
    }

    #[DataProvider('bodyShortcutWithBodyCases')]
    public function testBodyShortcutWhenBodyGivenThenBodyIsPropagated(Closure $factory, array $body): void
    {
        /** @Given a shortcut that accepts a body */

        /** @When the factory is called with a body */
        $request = $factory();

        /** @Then the body is propagated */
        self::assertSame($body, $request->body());
    }

    public function testForWhenDistinctKeyHeadersGivenThenBothPresent(): void
    {
        /** @Given a Content-Type header */
        $contentType = ContentType::applicationJson();

        /** @And a Cache-Control header */
        $cacheControl = CacheControl::fromResponseDirectives(ResponseCacheDirectives::mustRevalidate());

        /** @When creating a request with both headers */
        $request = Request::for(
            method: Method::GET,
            url: '/dragons',
            headers: Headers::from($contentType, $cacheControl)
        );

        /** @Then both header keys are present in the merged result */
        self::assertCount(2, $request->headers()->toArray());
    }

    public function testForWhenSameHeaderProvidedTwiceThenLastOneWins(): void
    {
        /** @Given a Content-Type header with charset */
        $first = ContentType::applicationJson(charset: Charset::UTF_8);

        /** @And another Content-Type header without charset */
        $second = ContentType::applicationJson();

        /** @When creating the request with both (last one wins) */
        $request = Request::for(
            method: Method::POST,
            url: '/dragons',
            headers: Headers::from($first, $second)
        );

        /** @Then the last one wins for the Content-Type key */
        self::assertSame('application/json', $request->headers()->get('Content-Type'));
    }

    #[DataProvider('copies')]
    public function testCopyWhenTheRequestCarriesAFormThenKeepsTheForm(Closure $copy): void
    {
        /** @Given a request carrying a form */
        $request = Request::post(url: '/oauth/token')->withFormBody(fields: ['scope' => 'read write']);

        /** @When it is copied with another part replaced */
        $copied = $copy($request);

        /** @Then the form is kept */
        self::assertSame('scope=read+write', $copied->encodedBody());

        /** @And so is the header describing it */
        self::assertSame('application/x-www-form-urlencoded', $copied->headers()->get(name: 'Content-Type'));
    }

    #[DataProvider('shortcutWithHeadersCases')]
    public function testShortcutWhenHeadersGivenThenHeadersIsPropagated(Closure $factory, Headers $headers): void
    {
        /** @Given a shortcut factory called with specific headers */

        /** @When the factory is called with headers */
        $request = $factory();

        /** @Then the headers are propagated unchanged */
        self::assertSame($headers, $request->headers());
    }

    public function testWithFormBodyWhenContentTypeAlreadySetThenKeepsIt(): void
    {
        /** @Given a request with a Content-Type of its own */
        $request = Request::post(url: '/oauth/token')
            ->withHeader(name: 'content-type', value: 'application/x-www-form-urlencoded; charset=utf-8');

        /** @When a form is set */
        $updated = $request->withFormBody(fields: ['scope' => 'read']);

        /** @Then the header is kept, and it is the only one */
        self::assertSame(
            ['content-type' => 'application/x-www-form-urlencoded; charset=utf-8'],
            $updated->headers()->toArray()
        );
    }

    #[DataProvider('objects')]
    public function testWithObjectBodyWhenFieldsGivenThenEncodesAnObject(array $fields, string $expected): void
    {
        /** @Given a request without a body */
        $request = Request::patch(url: '/dragons/1');

        /** @When it is given the fields of an object */
        $actual = $request->withObjectBody(fields: $fields);

        /** @Then they are encoded as a JSON object */
        self::assertSame($expected, $actual->encodedBody());

        /** @And the body stays readable as it was given */
        self::assertSame($fields, $actual->body());
    }

    public function testWithHeaderWhenExistingNameGivenThenReplacesHeader(): void
    {
        /** @Given a request with a Content-Type header */
        $request = Request::post(
            url: '/dragons',
            headers: Headers::from(ContentType::applicationJson())
        );

        /** @When replacing the Content-Type header */
        $updated = $request->withHeader(name: 'Content-Type', value: 'text/plain');

        /** @Then the new value replaces the original */
        self::assertSame('text/plain', $updated->headers()->get('Content-Type'));

        /** @And the original instance retains its original value */
        self::assertSame('application/json', $request->headers()->get('Content-Type'));
    }

    public function testForWhenNonStandardMethodGivenThenMethodIsPreserved(): void
    {
        /** @When creating a request for a non-standard method */
        $request = Request::for(method: Method::OPTIONS, url: '/dragons');

        /** @Then the method is preserved */
        self::assertSame(Method::OPTIONS, $request->method());
    }

    public function testHeadersWhenRequestCreatedThenExposesHeadersInstance(): void
    {
        /** @Given a request */
        $request = Request::get(url: '/dragons');

        /** @When accessing headers */
        /** @Then a Headers instance is returned */
        self::assertInstanceOf(Headers::class, $request->headers());
    }

    #[DataProvider('formsWithObjects')]
    public function testWithFormBodyWhenFieldsCarryObjectsThenNoneIsDropped(array $fields, string $expected): void
    {
        /** @Given a request with a form whose fields carry objects */
        $request = Request::post(url: '/charges')->withFormBody(fields: $fields);

        /** @When the form is encoded */
        $encoded = $request->encodedBody();

        /** @Then each object is sent with what it shows or declares */
        self::assertSame($expected, urldecode((string)$encoded));
    }

    public function testHeadersWhenMixedCaseGivenThenLookupIsCaseInsensitive(): void
    {
        /** @Given a request with a Content-Type header */
        $request = Request::get(url: '/dragons', headers: Headers::from(ContentType::applicationJson()));

        /** @When looking up the header with different casing */
        /** @Then the lookup succeeds regardless of case */
        self::assertTrue($request->headers()->has('content-type'));
        self::assertSame('application/json', $request->headers()->get('CONTENT-TYPE'));
    }

    public function testWithFormBodyWhenTheRequestHasPartsThenKeepsTheOthers(): void
    {
        /** @Given a request with a JSON body and every other part */
        $request = Request::put(
            url: '/v1/orders',
            body: ['amount' => 1000],
            headers: Headers::fromArray(entries: ['X-Trace-Id' => 'abc-123']),
            queryParameters: ['dry' => 1]
        );

        /** @When a form replaces the body */
        $updated = $request->withFormBody(fields: ['amount' => 2000]);

        /** @Then the URL, the method and the query parameters are kept */
        self::assertSame(
            ['/v1/orders', Method::PUT, ['dry' => 1]],
            [$updated->url(), $updated->method(), $updated->queryParameters()]
        );

        /** @And the Content-Type is added to the headers */
        self::assertSame(
            ['X-Trace-Id' => 'abc-123', 'Content-Type' => 'application/x-www-form-urlencoded'],
            $updated->headers()->toArray()
        );

        /** @And the original request still carries JSON */
        self::assertSame('{"amount":1000}', $request->encodedBody());
    }

    public function testWithHeaderWhenCasingDiffersThenReplacesExistingEntry(): void
    {
        /** @Given a request with a Content-Type header stored under mixed case */
        $request = Request::post(
            url: '/dragons',
            headers: Headers::from(ContentType::applicationJson())
        );

        /** @When replacing using a different casing */
        $updated = $request->withHeader(name: 'content-type', value: 'text/plain');

        /** @Then only one Content-Type entry exists, and it carries the new value */
        self::assertSame('text/plain', $updated->headers()->get('Content-Type'));
        self::assertCount(1, $updated->headers()->toArray());
    }

    public function testWithoutHeaderWhenNameIsInvalidThenHeaderNameIsInvalid(): void
    {
        /** @Given a request */
        $request = Request::get(url: '/dragons');

        /** @Then an exception naming the header is raised */
        $this->expectException(HeaderNameIsInvalid::class);
        $this->expectExceptionMessage('Header name <Content-Type:> is invalid.');

        /** @When a name that no header can have is removed */
        $request->withoutHeader(name: 'Content-Type:');
    }

    public function testForWhenQueryParametersGivenThenPreservesArrayInProperty(): void
    {
        /** @Given query parameters */
        $queryParameters = ['sort' => 'name', 'order' => 'asc'];

        /** @When creating the request with query parameters */
        $request = Request::for(method: Method::GET, url: '/dragons', queryParameters: $queryParameters);

        /** @Then the query parameters are preserved */
        self::assertSame($queryParameters, $request->queryParameters());
    }

    #[DataProvider('shortcutWithDefaultHeadersCases')]
    public function testShortcutWhenHeadersOmittedThenHeadersDefaultsToEmptySet(Closure $factory): void
    {
        /** @Given a shortcut factory called without headers */

        /** @When the factory is called without headers */
        $request = $factory();

        /** @Then the headers default to an empty set */
        self::assertSame([], $request->headers()->toArray());
    }

    public function testWithUrlWhenInvokedThenReturnsNewInstanceWithReplacedUrl(): void
    {
        /** @Given a request with an original URL */
        $request = Request::get(url: '/dragons');

        /** @When calling withUrl */
        $updated = $request->withUrl(url: '/dragons/42');

        /** @Then a new instance is returned with the URL replaced */
        self::assertNotSame($request, $updated);
        self::assertSame('/dragons/42', $updated->url());
        self::assertSame('/dragons', $request->url());
    }

    #[DataProvider('jsonBodiesWithObjects')]
    public function testEncodedBodyWhenTheBodyCarriesObjectsThenNoneLosesItsState(array $body, string $expected): void
    {
        /** @Given a request whose body carries objects */
        $request = Request::post(url: '/charges', body: $body);

        /** @When the body is encoded */
        $encoded = $request->encodedBody();

        /** @Then each object is sent with what it shows or declares */
        self::assertSame($expected, $encoded);
    }

    public function testForWhenMethodAndUrlGivenThenAccessorsReturnSuppliedValues(): void
    {
        /** @When creating a request for a specific method and URL */
        $request = Request::for(method: Method::GET, url: 'https://api.example.com/dragons');

        /** @Then accessors return the supplied values */
        self::assertSame('https://api.example.com/dragons', $request->url());
        self::assertSame(Method::GET, $request->method());
        self::assertNull($request->body());
        self::assertNull($request->queryParameters());
        self::assertSame([], $request->headers()->toArray());
    }

    public function testWithFormBodyWhenAFieldRefersToItselfThenStopsAtTheDepthLimit(): void
    {
        /** @Given fields carrying an object */
        $fields = ['fee' => new Fee(cents: 5)];

        /** @And they refer to themselves */
        $fields['self'] = &$fields;

        /** @When the form is encoded */
        $encoded = Request::post(url: '/charges')->withFormBody(fields: $fields)->encodedBody();

        /** @Then the object is sent once for each level */
        self::assertSame(64, substr_count((string)$encoded, 'cents'));
    }

    public function testWithMergedHeadersWhenCustomConflictsWithDefaultThenCustomWins(): void
    {
        /** @Given a request with a custom Content-Type header */
        $request = Request::post(
            url: '/dragons',
            headers: Headers::from(ContentType::applicationJson(charset: Charset::UTF_8))
        );

        /** @And defaults that include the same header */
        $defaults = Headers::fromArray(entries: ['Content-Type' => 'application/json', 'Accept' => 'application/json']);

        /** @When merging defaults under the existing headers */
        $resolved = $request->withMergedHeaders(defaults: $defaults);

        /** @Then the custom header wins over the default */
        self::assertSame('application/json; charset=utf-8', $resolved->headers()->get('Content-Type'));
        self::assertSame('application/json', $resolved->headers()->get('Accept'));
    }

    #[DataProvider('shortcutWithQueryCases')]
    public function testShortcutWhenQueryParametersGivenThenQueryParametersArePropagated(
        Closure $factory,
        array $queryParameters
    ): void {
        /** @Given a shortcut factory called with query parameters */

        /** @When the factory is called with query parameters */
        $request = $factory();

        /** @Then the query parameters are propagated */
        self::assertSame($queryParameters, $request->queryParameters());
    }

    public function testEncodedBodyWhenBodyCannotBeEncodedThenThrowsRequestBodyIsNotEncodable(): void
    {
        /** @Given a request whose body carries a number JSON cannot represent */
        $request = Request::post(url: '/dragons', body: ['ratio' => NAN]);

        try {
            /** @When the body is encoded */
            $request->encodedBody();
            self::fail('RequestBodyIsNotEncodable was expected.');
        } catch (RequestBodyIsNotEncodable $exception) {
            /** @Then the exception tells the reason */
            self::assertSame(
                'Request body cannot be encoded as JSON: Inf and NaN cannot be JSON encoded.',
                $exception->getMessage()
            );

            /** @And it preserves the failure of the encoder */
            self::assertSame(JSON_ERROR_INF_OR_NAN, $exception->getPrevious()?->getCode());
        }
    }

    public function testWithPathParametersWhenInvokedThenReturnsNewInstanceWithReplacedPathParameters(): void
    {
        /** @Given a request with original path parameters */
        $request = Request::get(url: '/dragons/{id}')->withPathParameters(pathParameters: ['id' => 'Hydra']);

        /** @When calling withPathParameters */
        $updated = $request->withPathParameters(pathParameters: ['id' => 'Smaug']);

        /** @Then a new instance is returned with the path parameters replaced */
        self::assertNotSame($request, $updated);
        self::assertSame(['id' => 'Smaug'], $updated->pathParameters());
        self::assertSame(['id' => 'Hydra'], $request->pathParameters());
    }

    public function testWithQueryParametersWhenInvokedThenReturnsNewInstanceWithReplacedQueryParameters(): void
    {
        /** @Given a request with original query parameters */
        $request = Request::get(url: '/dragons', queryParameters: ['sort' => 'name']);

        /** @When calling withQueryParameters */
        $updated = $request->withQueryParameters(queryParameters: ['order' => 'asc']);

        /** @Then a new instance is returned with the query parameters replaced */
        self::assertNotSame($request, $updated);
        self::assertSame(['order' => 'asc'], $updated->queryParameters());
        self::assertSame(['sort' => 'name'], $request->queryParameters());
    }

    public static function forms(): array
    {
        return [
            'text'              => [['grant_type' => 'client_credentials'], 'grant_type=client_credentials'],
            'no fields'         => [[], ''],
            'booleans'          => [['active' => true, 'deleted' => false], 'active=1&deleted=0'],
            'numbers'           => [['amount' => 1000, 'rate' => 1.5], 'amount=1000&rate=1.5'],
            'an empty text'     => [['name' => '', 'age' => 1], 'name=&age=1'],
            'null fields'       => [['name' => null, 'tags' => ['a', null, 'c']], 'tags%5B0%5D=a&tags%5B2%5D=c'],
            'empty arrays'      => [['tags' => [], 'age' => 1], 'age=1'],
            'nested arrays'     => [['card' => ['holder' => ['name' => 'Ada']]], 'card%5Bholder%5D%5Bname%5D=Ada'],
            'reserved symbols'  => [['redirect' => 'https://a.b/?c=d&e'], 'redirect=https%3A%2F%2Fa.b%2F%3Fc%3Dd%26e'],
            'spaces and pluses' => [['name' => 'a b+c'], 'name=a+b%2Bc']
        ];
    }

    public static function copies(): array
    {
        return [
            'withUrl'             => [static fn(Request $request): Request => $request->withUrl(url: '/v2/token')],
            'withHeader'          => [
                static fn(Request $request): Request => $request->withHeader(name: 'X-Trace-Id', value: 'abc-123')
            ],
            'withMergedHeaders'   => [
                static fn(Request $request): Request => $request->withMergedHeaders(
                    defaults: Headers::from(ContentType::applicationJson())
                )
            ],
            'withPathParameters'  => [
                static fn(Request $request): Request => $request->withPathParameters(pathParameters: ['id' => '1'])
            ],
            'withQueryParameters' => [
                static fn(Request $request): Request => $request->withQueryParameters(queryParameters: ['a' => 1])
            ]
        ];
    }

    public static function objects(): array
    {
        return [
            'no fields'       => [[], '{}'],
            'named fields'    => [['tags' => ['a'], 'name' => 'Hydra'], '{"tags":["a"],"name":"Hydra"}'],
            'numbered fields' => [['a', 'b'], '{"0":"a","1":"b"}'],
            'a value'         => [['fee' => new Fee(cents: 5)], '{"fee":{"cents":5}}']
        ];
    }

    public static function jsonBodies(): array
    {
        return [
            'absent' => [null, null],
            'empty'  => [[], '[]'],
            'fields' => [['url' => 'https://a.b', 'active' => true], '{"url":"https://a.b","active":true}']
        ];
    }

    public static function formsWithObjects(): array
    {
        return [
            'an instant'                         => [
                ['at' => Instant::fromString(value: '2026-01-02T03:04:05+00:00'), 'limit' => 5],
                'at=2026-01-02T03:04:05+00:00&limit=5'
            ],
            'a value'                            => [['fee' => new Fee(cents: 5)], 'fee[cents]=5'],
            'a value in a list'                  => [['fees' => [new Fee(cents: 5)]], 'fees[0][cents]=5'],
            'a text'                             => [['reference' => new Reference(code: 'A1')], 'reference=A1'],
            'an enum without values'             => [['color' => Color::RED], 'color=RED'],
            'an enum with values'                => [['status' => Status::PAID], 'status=1'],
            'an object with properties'          => [
                ['dragon' => new Dragon(name: 'Hydra', weight: 1.5)],
                'dragon[name]=Hydra&dragon[weight]=1.5'
            ],
            'a declared form with visible state' => [['receipt' => new Receipt(code: 'A1')], 'receipt[code]=A1'],
            'a failure'                          => [['error' => new RuntimeException('SECRET'), 'id' => 1], 'id=1'],
            'a value that fails to give a form'  => [
                ['draft' => new Draft(fields: static fn(): array => throw new LogicException('Not ready.')), 'id' => 1],
                'id=1'
            ]
        ];
    }

    public static function noBodyShortcutCases(): array
    {
        return [
            'GET'    => [static fn(): Request => Request::get(url: '/dragons')],
            'DELETE' => [static fn(): Request => Request::delete(url: '/dragons')],
            'HEAD'   => [static fn(): Request => Request::head(url: '/dragons')]
        ];
    }

    public static function shortcutMethodCases(): array
    {
        return [
            'GET'    => [Method::GET, static fn(): Request => Request::get(url: '/dragons')],
            'POST'   => [Method::POST, static fn(): Request => Request::post(url: '/dragons')],
            'PUT'    => [Method::PUT, static fn(): Request => Request::put(url: '/dragons')],
            'PATCH'  => [Method::PATCH, static fn(): Request => Request::patch(url: '/dragons')],
            'DELETE' => [Method::DELETE, static fn(): Request => Request::delete(url: '/dragons')],
            'HEAD'   => [Method::HEAD, static fn(): Request => Request::head(url: '/dragons')]
        ];
    }

    public static function jsonBodiesWithObjects(): array
    {
        return [
            'a value'                => [['fee' => new Fee(cents: 5)], '{"fee":{"cents":5}}'],
            'a text'                 => [['reference' => new Reference(code: 'A1')], '{"reference":"A1"}'],
            'an empty object'        => [['meta' => new stdClass()], '{"meta":{}}'],
            'an enum without values' => [['color' => Color::RED], '{"color":"RED"}'],
            'a failure'              => [['error' => new RuntimeException('SECRET')], '{"error":{}}']
        ];
    }

    public static function shortcutWithQueryCases(): array
    {
        $queryParameters = ['sort' => 'name', 'order' => 'asc'];

        return [
            'GET'    => [
                static fn(): Request => Request::get(url: '/dragons', queryParameters: $queryParameters),
                $queryParameters
            ],
            'POST'   => [
                static fn(): Request => Request::post(url: '/dragons', queryParameters: $queryParameters),
                $queryParameters
            ],
            'PUT'    => [
                static fn(): Request => Request::put(url: '/dragons', queryParameters: $queryParameters),
                $queryParameters
            ],
            'PATCH'  => [
                static fn(): Request => Request::patch(url: '/dragons', queryParameters: $queryParameters),
                $queryParameters
            ],
            'DELETE' => [
                static fn(): Request => Request::delete(url: '/dragons', queryParameters: $queryParameters),
                $queryParameters
            ],
            'HEAD'   => [
                static fn(): Request => Request::head(url: '/dragons', queryParameters: $queryParameters),
                $queryParameters
            ]
        ];
    }

    public static function shortcutWithHeadersCases(): array
    {
        $headers = Headers::from(ContentType::applicationJson());

        return [
            'GET'    => [static fn(): Request => Request::get(url: '/dragons', headers: $headers), $headers],
            'POST'   => [static fn(): Request => Request::post(url: '/dragons', headers: $headers), $headers],
            'PUT'    => [static fn(): Request => Request::put(url: '/dragons', headers: $headers), $headers],
            'PATCH'  => [static fn(): Request => Request::patch(url: '/dragons', headers: $headers), $headers],
            'DELETE' => [static fn(): Request => Request::delete(url: '/dragons', headers: $headers), $headers],
            'HEAD'   => [static fn(): Request => Request::head(url: '/dragons', headers: $headers), $headers]
        ];
    }

    public static function bodyShortcutNullBodyCases(): array
    {
        return [
            'POST'  => [static fn(): Request => Request::post(url: '/dragons')],
            'PUT'   => [static fn(): Request => Request::put(url: '/dragons')],
            'PATCH' => [static fn(): Request => Request::patch(url: '/dragons')]
        ];
    }

    public static function bodyShortcutWithBodyCases(): array
    {
        $body = ['name' => 'Smaug', 'type' => 'fire'];

        return [
            'POST'  => [static fn(): Request => Request::post(url: '/dragons', body: $body), $body],
            'PUT'   => [static fn(): Request => Request::put(url: '/dragons', body: $body), $body],
            'PATCH' => [static fn(): Request => Request::patch(url: '/dragons', body: $body), $body]
        ];
    }

    public static function shortcutWithDefaultHeadersCases(): array
    {
        return [
            'GET'    => [static fn(): Request => Request::get(url: '/dragons')],
            'POST'   => [static fn(): Request => Request::post(url: '/dragons')],
            'PUT'    => [static fn(): Request => Request::put(url: '/dragons')],
            'PATCH'  => [static fn(): Request => Request::patch(url: '/dragons')],
            'DELETE' => [static fn(): Request => Request::delete(url: '/dragons')],
            'HEAD'   => [static fn(): Request => Request::head(url: '/dragons')]
        ];
    }
}
