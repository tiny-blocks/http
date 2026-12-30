<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Server;

use Closure;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Utils;
use JsonException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Test\TinyBlocks\Http\Unit\BrokenStream;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\MethodIsUnknown;
use TinyBlocks\Http\Exceptions\RequestBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotJson;
use TinyBlocks\Http\Method;
use TinyBlocks\Http\Server\Decoded\DecodedRequest;
use TinyBlocks\Http\Server\Request;

final class RequestTest extends TestCase
{
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    #[DataProvider('absentCookies')]
    public function testCookieWhenAbsentThenReturnsNull(array $cookies): void
    {
        /** @Given a server request without the looked-up cookie */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withCookieParams($cookies);

        /** @When the cookie is read */
        $cookie = Request::from(request: $serverRequest)->cookie(name: 'session');

        /** @Then null is returned */
        self::assertNull($cookie);
    }

    #[DataProvider('cookieValues')]
    public function testCookieWhenPresentThenExposesItsValue(string|array $value, string $text, array $entries): void
    {
        /** @Given a server request carrying a cookie */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withCookieParams(['session' => $value]);

        /** @When the cookie is read */
        $cookie = Request::from(request: $serverRequest)->cookie(name: 'session');

        /** @Then its text is exposed */
        self::assertSame($text, $cookie?->toString());

        /** @And its entries are exposed */
        self::assertSame($entries, $cookie->toArray());
    }

    public function testDecodeWhenUriGivenThenExposesAsString(): void
    {
        /** @Given a full URI on the server request */
        $expectedUri = 'https://api.example.com/v1/dragons?sort=name&order=asc';
        $serverRequest = new ServerRequest(method: 'GET', uri: $expectedUri);

        /** @When decoding the URI */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->toString();

        /** @Then the URI string matches */
        self::assertSame($expectedUri, $actual);
    }

    public function testHeaderWhenHeaderAbsentThenReturnsNull(): void
    {
        /** @Given a server request without the looked-up header */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com');

        /** @When asking for a header that is not present */
        /** @Then null is returned */
        self::assertNull(Request::from(request: $serverRequest)->header(name: 'X-Missing'));
    }

    #[DataProvider('refusedForms')]
    public function testJsonBodyWhenTheBodyIsAFormThenIsEmpty(
        string $content,
        ?array $fields,
        string $contentType
    ): void {
        /** @Given a server request carrying a form */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/dragons')
            ->withHeader('Content-Type', $contentType)
            ->withParsedBody($fields)
            ->withBody($this->factory->createStream($content));

        /** @When the body is read as JSON only */
        $body = Request::from(request: $serverRequest)->jsonBody();

        /** @Then none of its fields is exposed */
        self::assertSame([], $body->toArray());
    }

    #[DataProvider('unreadableBodies')]
    public function testBodyWhenTheBodyIsUnreadableThenIsEmpty(string $content): void
    {
        /** @Given a server request whose body is not a JSON object or array */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/dragons')
            ->withBody($this->factory->createStream($content));

        /** @When the body is read */
        $body = Request::from(request: $serverRequest)->body();

        /** @Then it is empty */
        self::assertSame([], $body->toArray());
    }

    public function testOnlyWhenNoKeysGivenThenReturnsEmptyMap(): void
    {
        /** @Given a server request carrying route attributes */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', ['name' => '/v1/dragons/{id}', 'id' => 'dragon-id']);

        /** @When extracting with no requested keys */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->route()->only(keys: []);

        /** @Then the resulting map is empty */
        self::assertSame([], $actual);
    }

    public function testQueryWhenUriHasParametersThenReturnsThem(): void
    {
        /** @Given a server request carrying query string parameters */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withQueryParams(['sort' => 'name', 'order' => 'asc']);

        /** @When asking for the query parameters */
        $actual = Request::from(request: $serverRequest)->query();

        /** @Then the query parameters are exposed */
        self::assertSame(['sort' => 'name', 'order' => 'asc'], $actual->toArray());
        self::assertSame('name', $actual->get(key: 'sort')->toString());
    }

    #[DataProvider('formBodies')]
    public function testDecodeWhenBodyIsAFormThenExposesItsFields(
        string $content,
        ?array $fields,
        array $expected,
        string $contentType
    ): void {
        /** @Given a server request carrying a form */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/contact')
            ->withHeader('Content-Type', $contentType)
            ->withParsedBody($fields)
            ->withBody($this->factory->createStream($content));

        /** @When the body is decoded */
        $body = Request::from(request: $serverRequest)->decode()->body();

        /** @Then its fields are exposed */
        self::assertSame($expected, $body->toArray());
    }

    #[DataProvider('unreadableBodies')]
    public function testJsonBodyWhenTheBodyIsUnreadableThenIsEmpty(string $content): void
    {
        /** @Given a server request whose body is not a JSON object or array, with fields already parsed */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/dragons')
            ->withBody($this->factory->createStream($content))
            ->withParsedBody(['name' => 'Hydra']);

        /** @When the body is read as JSON only */
        $body = Request::from(request: $serverRequest)->jsonBody();

        /** @Then it is empty */
        self::assertSame([], $body->toArray());
    }

    public function testRawBodyWhenBodyEmptyThenReturnsEmptyString(): void
    {
        /** @Given a server request with an empty body */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com')
            ->withBody($this->factory->createStream(''));

        /** @When reading the raw body */
        $actual = Request::from(request: $serverRequest)->rawBody();

        /** @Then an empty string is returned */
        self::assertSame('', $actual);
    }

    public function testHeadersWhenANameIsNumericThenExposesEachOne(): void
    {
        /** @Given a server request with a header whose name is a number */
        $serverRequest = new ServerRequest(
            method: 'GET',
            uri: 'https://api.example.com',
            headers: ['123' => 'x', 'X-Trace' => 'abc-123']
        );

        /** @When every header is read */
        $headers = Request::from(request: $serverRequest)->headers();

        /** @Then each one is exposed */
        self::assertSame('x', $headers->get(name: '123'));
        self::assertSame('abc-123', $headers->get(name: 'x-trace'));
    }

    public function testDecodeWhenBodyGivenThenExposesTypedAccessors(): void
    {
        /** @Given a payload to send */
        $payload = [
            'id'           => PHP_INT_MAX,
            'name'         => 'Drakengard Firestorm',
            'type'         => 'Dragon',
            'weight'       => 6000.00,
            'skills'       => ['Fire Breath', 'Flight', 'Regeneration'],
            'is_legendary' => true
        ];

        /** @And a real PSR-7 server request with that JSON body */
        $json = json_encode($payload, (JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        $serverRequest = new ServerRequest(
            method: 'POST',
            uri: 'https://api.example.com/dragons',
            body: $this->factory->createStream($json)
        );

        /** @When decoding the request body */
        $actual = Request::from(request: $serverRequest)->decode()->body();

        /** @Then every typed accessor matches the original payload */
        self::assertSame($payload, $actual->toArray());
        self::assertSame($payload['id'], $actual->get(key: 'id')->toInteger());
        self::assertSame($payload['name'], $actual->get(key: 'name')->toString());
        self::assertSame($payload['type'], $actual->get(key: 'type')->toString());
        self::assertSame($payload['weight'], $actual->get(key: 'weight')->toFloat());
        self::assertSame($payload['skills'], $actual->get(key: 'skills')->toArray());
        self::assertSame($payload['is_legendary'], $actual->get(key: 'is_legendary')->toBoolean());
    }

    public function testDecodeWhenRouteAttributeIsScalarThenExposesIt(): void
    {
        /** @Given a scalar route attribute value */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', 'dragon-id');

        /** @When decoding the route attribute */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->route()->get(key: 'id');

        /** @Then the value is returned */
        self::assertSame('dragon-id', $actual->toString());
    }

    #[DataProvider('jsonBodies')]
    public function testJsonBodyWhenTheBodyIsJsonThenExposesItsFields(
        string $content,
        ?array $fields,
        array $expected,
        ?string $contentType
    ): void {
        /** @Given a server request carrying a JSON body */
        $serverRequest = new ServerRequest(
            method: 'POST',
            uri: 'https://api.example.com/dragons',
            headers: array_filter(['Content-Type' => $contentType]),
            body: $this->factory->createStream($content)
        )->withParsedBody($fields);

        /** @When the body is read as JSON only */
        $body = Request::from(request: $serverRequest)->jsonBody();

        /** @Then its fields are exposed */
        self::assertSame($expected, $body->toArray());
    }

    public function testMethodWhenPostRequestGivenThenReturnsPostEnum(): void
    {
        /** @Given a POST server request */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com');

        /** @When asking for the typed method */
        $actual = Request::from(request: $serverRequest)->method();

        /** @Then the Method enum is returned */
        self::assertSame(Method::POST, $actual);
    }

    public function testDecodeWhenRouteHasSingleAttributeThenExposesIt(): void
    {
        /** @Given a route attribute carrying a single id */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com/dragons/dragon-id')
            ->withAttribute('__route__', ['name' => '/v1/dragons/{id}', 'id' => 'dragon-id']);

        /** @When decoding the route attribute */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->route()->get(key: 'id');

        /** @Then the value is returned as a string */
        self::assertSame('dragon-id', $actual->toString());
    }

    public function testBodyWhenJsonIsDeclaredAsTextThenExposesItsFields(): void
    {
        /** @Given a server request whose JSON is declared as plain text */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/dragons')
            ->withHeader('Content-Type', 'text/plain')
            ->withBody($this->factory->createStream('{"name":"Hydra"}'));

        /** @When the body is read */
        $body = Request::from(request: $serverRequest)->body();

        /** @Then its fields are exposed */
        self::assertSame(['name' => 'Hydra'], $body->toArray());
    }

    public function testDecodeWhenStreamAdvancedThenStillParsesFromStart(): void
    {
        /** @Given a seekable stream advanced past its start */
        $stream = $this->factory->createStream('{"name":"Hydra"}');
        $stream->getContents();

        /** @And a server request using that stream */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com')
            ->withBody($stream);

        /** @When decoding the request body */
        $decoded = Request::from(request: $serverRequest)->decode()->body();

        /** @Then the body parses correctly despite the stream position */
        self::assertSame('Hydra', $decoded->get(key: 'name')->toString());

        /** @And the stream is rewound so it can be re-read */
        self::assertSame('{"name":"Hydra"}', $stream->getContents());
    }

    #[DataProvider('httpMethodsProvider')]
    public function testMethodWhenAnyHttpVerbGivenThenReturnsMatchingEnum(
        string $methodString,
        Method $expectedMethod
    ): void {
        /** @Given a server request with the specified HTTP verb */
        $serverRequest = new ServerRequest(method: $methodString, uri: 'https://api.example.com');

        /** @When asking for the typed method */
        $actual = Request::from(request: $serverRequest)->method();

        /** @Then the Method enum matches */
        self::assertSame($expectedMethod, $actual);
        self::assertSame($methodString, $actual->value);
    }

    public function testHeadersWhenMultiValueHeaderGivenThenFoldsWithComma(): void
    {
        /** @Given a server request carrying a multi-value Accept header */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withHeader('Accept', 'application/json')
            ->withAddedHeader('Accept', 'text/html');

        /** @When asking for the typed headers */
        $actual = Request::from(request: $serverRequest)->headers();

        /** @Then the multi-value header line is folded with a comma separator */
        self::assertSame('application/json, text/html', $actual->get('Accept'));
    }

    #[DataProvider('readableBodies')]
    public function testBodyOrFailWhenTheBodyIsReadableThenExposesItsFields(
        string $content,
        ?array $fields,
        array $expected,
        ?string $contentType
    ): void {
        /** @Given a server request carrying a readable body */
        $serverRequest = new ServerRequest(
            method: 'POST',
            uri: 'https://api.example.com/dragons',
            headers: array_filter(['Content-Type' => $contentType]),
            body: $this->factory->createStream($content)
        )->withParsedBody($fields);

        /** @When the body is read strictly */
        $body = Request::from(request: $serverRequest)->bodyOrFail();

        /** @Then its fields are exposed */
        self::assertSame($expected, $body->toArray());
    }

    public function testDecodeWhenInvalidJsonBodyGivenThenReturnsEmptyArray(): void
    {
        /** @Given a non-JSON body */
        $serverRequest = (new ServerRequest(method: 'POST', uri: 'https://api.example.com'))
            ->withBody($this->factory->createStream('{not valid json]'));

        /** @When decoding */
        $decoded = Request::from(request: $serverRequest)->decode();

        /** @Then the body gracefully returns an empty array */
        self::assertSame([], $decoded->body()->toArray());
    }

    public function testDecodeWhenManualAttributesInjectedThenExposesValues(): void
    {
        /** @Given a request manually injecting route params via withAttribute() */
        $serverRequest = (new ServerRequest(method: 'POST', uri: 'https://api.example.com'))
            ->withAttribute('__route__', ['id' => 'manually-injected', 'status' => 'active']);

        /** @When decoding */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then the injected values are returned */
        self::assertSame('manually-injected', $route->get(key: 'id')->toString());
        self::assertSame('active', $route->get(key: 'status')->toString());
    }

    public function testDecodeWhenQueryParamsAbsentThenSafeDefaultsReturned(): void
    {
        /** @Given a server request with no query parameters */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com');

        /** @When decoding the query parameters */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->queryParameters();

        /** @Then safe defaults are returned */
        self::assertSame([], $actual->toArray());
        self::assertSame('', $actual->get(key: 'sort')->toString());
        self::assertSame(0, $actual->get(key: 'page')->toInteger());
        self::assertSame(0.00, $actual->get(key: 'price')->toFloat());
        self::assertFalse($actual->get(key: 'active')->toBoolean());
    }

    public function testDecodeWhenRouteHasMultipleAttributesThenExposesEach(): void
    {
        /** @Given a set of route attributes */
        $attributes = ['id' => 'dragon-id', 'skill' => 'dragon-skill', 'weight' => 6000.00];

        /** @And a server request carrying those attributes under the canonical route key */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', ['name' => '/v1/dragons/{id}/skills/{skill}', ...$attributes]);

        /** @When decoding each attribute */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then each typed accessor matches */
        self::assertSame($attributes['id'], $route->get(key: 'id')->toString());
        self::assertSame($attributes['skill'], $route->get(key: 'skill')->toString());
        self::assertSame($attributes['weight'], $route->get(key: 'weight')->toFloat());
    }

    public function testMethodWhenItHasNoNamedCaseThenThrowsMethodIsUnknown(): void
    {
        /** @Given a server request whose method the enum does not name */
        $request = Request::from(request: new ServerRequest(method: 'PROPFIND', uri: 'https://api.example.com'));

        /** @Then an exception naming the method is raised */
        $this->expectException(MethodIsUnknown::class);
        $this->expectExceptionMessage('Method <PROPFIND> has no named Method case.');

        /** @When the method is read */
        $request->method();
    }

    public function testOnlyWhenAbsentKeyRequestedThenMapWrapsNullForThatKey(): void
    {
        /** @Given a server request carrying a single route attribute */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', ['name' => '/v1/dragons/{id}', 'id' => 'dragon-id']);

        /** @When extracting a present key alongside an absent one */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->route()->only(keys: ['id', 'missing']);

        /** @Then both requested keys are present in the map */
        self::assertSame(['id', 'missing'], array_keys($actual));

        /** @And the present key resolves to its value */
        self::assertSame('dragon-id', $actual['id']->toString());

        /** @And the absent key resolves to an Attribute wrapping null */
        self::assertSame('', $actual['missing']->toString());
    }

    public function testUriWhenARouteParameterIsReadThenTheBodyIsNotConsumed(): void
    {
        /** @Given a body that can be read only once */
        $upload = new NoSeekStream(Utils::streamFor('{"name":"Hydra"}'));

        /** @And a server request carrying it and a route parameter */
        $serverRequest = new ServerRequest(method: 'PUT', uri: 'https://api.example.com/dragons/42', body: $upload)
            ->withAttribute('__route__', ['id' => '42']);

        /** @When the route parameter is read */
        $id = Request::from(request: $serverRequest)->uri()->route()->get(key: 'id');

        /** @Then the parameter is exposed */
        self::assertSame(42, $id->toInteger());

        /** @And the whole body can still be read */
        self::assertSame('{"name":"Hydra"}', $upload->getContents());
    }

    public function testDecodeWhenBodyIsJsonAndAlsoParsedThenTheRawBodyIsUsed(): void
    {
        /** @Given a server request whose JSON body was also parsed by the framework */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/orders')
            ->withHeader('Content-Type', 'application/json')
            ->withParsedBody(['id' => 1])
            ->withBody($this->factory->createStream('{"id":2}'));

        /** @When the body is decoded */
        $body = Request::from(request: $serverRequest)->decode()->body();

        /** @Then the raw body is the one read */
        self::assertSame(['id' => 2], $body->toArray());
    }

    public function testDecodeWhenDirectAttributesPresentThenFallbackResolves(): void
    {
        /** @Given a request that stores route params as direct attributes */
        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withAttribute('id', '123')
            ->withAttribute('email', 'user@example.com');

        /** @When decoding with the default route() */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then direct attributes resolve as fallback */
        self::assertSame('123', $route->get(key: 'id')->toString());
        self::assertSame('user@example.com', $route->get(key: 'email')->toString());
    }

    public function testDecodeWhenQueryParamsPresentThenExposesTypedAccessors(): void
    {
        /** @Given query parameters present on the request URI */
        $queryParams = ['sort' => 'name', 'order' => 'asc', 'limit' => '50', 'active' => 'true'];

        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withQueryParams($queryParams);

        /** @When decoding the query parameters */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->queryParameters();

        /** @Then every accessor matches */
        self::assertSame($queryParams, $actual->toArray());
        self::assertSame($queryParams['sort'], $actual->get(key: 'sort')->toString());
        self::assertSame($queryParams['order'], $actual->get(key: 'order')->toString());
        self::assertSame(50, $actual->get(key: 'limit')->toInteger());
        self::assertTrue($actual->get(key: 'active')->toBoolean());
    }

    public function testRawBodyWhenSeekableBodyReadThenDecodeStillSeesFullBody(): void
    {
        /** @Given a server request with a seekable JSON body */
        $serverRequest = new ServerRequest(
            method: 'POST',
            uri: 'https://api.example.com',
            body: $this->factory->createStream('{"name":"Hydra"}')
        );

        /** @And a typed wrapper over that request */
        $request = Request::from(request: $serverRequest);

        /** @When reading the raw body */
        $actual = $request->rawBody();

        /** @Then the raw body is returned */
        self::assertSame('{"name":"Hydra"}', $actual);

        /** @And a subsequent decode still reads the full body */
        self::assertSame('Hydra', $request->decode()->body()->get(key: 'name')->toString());
    }

    public function testUriWhenTheRouteIsNamedThenTheKnownAttributesAreIgnored(): void
    {
        /** @Given a server request with parameters only under a known attribute */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('_route_params', ['id' => '42']);

        /** @When the parameter is read from another attribute */
        $id = Request::from(request: $serverRequest)->uri()->route(name: 'my_route')->get(key: 'id');

        /** @Then it is absent */
        self::assertSame('', $id->toString());
    }

    #[DataProvider('bodyReadings')]
    public function testBodyReadingWhenTheStreamFailsThenRequestBodyIsIncomplete(Closure $read): void
    {
        /** @Given the failure of a stream whose body was read before and cannot be read again */
        $failure = new RuntimeException('Stream is closed.');

        /** @And a server request over that stream */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com')
            ->withBody(new BrokenStream(failure: $failure, payload: ''));

        try {
            /** @When its body is read */
            $read(Request::from(request: $serverRequest));
            self::fail('RequestBodyIsIncomplete was expected.');
        } catch (RequestBodyIsIncomplete $exception) {
            /** @Then the exception tells the reason */
            self::assertSame('Request body could not be read to its end: Stream is closed.', $exception->getMessage());

            /** @And it preserves the failure of the stream */
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    public function testDecodeWhenRouteObjectExposesPublicPropertyThenResolvesIt(): void
    {
        /** @Given a route object exposing public properties */
        $routeObject = new class {
            public array $arguments = ['id' => '10', 'name' => 'Hydra'];
        };

        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withAttribute('__route__', $routeObject);

        /** @When decoding */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then public property values resolve */
        self::assertSame('10', $route->get(key: 'id')->toString());
        self::assertSame('Hydra', $route->get(key: 'name')->toString());
    }

    public function testDecodeWhenSlimStyleRouteObjectGivenThenResolvesArguments(): void
    {
        /** @Given a Slim-style route object that stores params in getArguments() */
        $routeObject = new class {
            public function getArguments(): array
            {
                return ['id' => '42', 'email' => 'dragon@fire.com'];
            }
        };

        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', $routeObject);

        /** @When decoding the route */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then the params resolve from the object */
        self::assertSame('42', $route->get(key: 'id')->toString());
        self::assertSame(42, $route->get(key: 'id')->toInteger());
        self::assertSame('dragon@fire.com', $route->get(key: 'email')->toString());
    }

    public function testDecodeWhenSymfonyAttributePresentThenFallbackScanFindsIt(): void
    {
        /** @Given Symfony stores params under _route_params and default __route__ is absent */
        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withAttribute('_route_params', ['id' => '55']);

        /** @When decoding with the default route() */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then the fallback scan finds params under _route_params */
        self::assertSame('55', $route->get(key: 'id')->toString());
    }

    public function testHeaderWhenHeaderPresentThenReturnsAttributeWrappingValue(): void
    {
        /** @Given a server request carrying a Content-Type header */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withHeader('Content-Type', 'application/json');

        /** @When asking for the single header as a typed attribute */
        $actual = Request::from(request: $serverRequest)->header(name: 'content-type');

        /** @Then the attribute wraps the folded header value */
        self::assertSame('application/json', $actual?->toString());
    }

    public function testRawBodyWhenBodyGivenThenReturnsExactBytesWithoutDecoding(): void
    {
        /** @Given a server request with a raw body carrying insignificant whitespace */
        $serverRequest = new ServerRequest(
            method: 'POST',
            uri: 'https://api.example.com',
            body: $this->factory->createStream('{ "name" : "Hydra" }')
        );

        /** @When reading the raw body */
        $actual = Request::from(request: $serverRequest)->rawBody();

        /** @Then the exact bytes are returned without JSON decoding */
        self::assertSame('{ "name" : "Hydra" }', $actual);
    }

    #[DataProvider('unreadableBodies')]
    public function testBodyOrFailWhenTheBodyIsUnreadableThenRequestBodyIsNotJson(string $content): void
    {
        /** @Given a server request whose body is not a JSON object or array */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/dragons')
            ->withBody($this->factory->createStream($content));

        /** @Then the body is refused without being repeated */
        $this->expectException(RequestBodyIsNotJson::class);
        $this->expectExceptionMessageMatches('/^Request body is not a JSON object or array\.$/D');

        /** @When the body is read strictly */
        Request::from(request: $serverRequest)->bodyOrFail();
    }

    public function testHeadersWhenMessageHasHeaderThenExposesItCaseInsensitively(): void
    {
        /** @Given a server request carrying a Content-Type header */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withHeader('Content-Type', 'application/json');

        /** @When asking for the typed headers */
        $actual = Request::from(request: $serverRequest)->headers();

        /** @Then the header is exposed and looked up case-insensitively */
        self::assertSame('application/json', $actual->get('content-type'));
        self::assertTrue($actual->has('Content-Type'));
    }

    public function testOnlyWhenSeveralPresentKeysGivenThenReturnsMapOfAttributes(): void
    {
        /** @Given a set of route attributes */
        $attributes = ['id' => 'dragon-id', 'skill' => 'fire-breath'];

        /** @And a server request carrying those attributes under the canonical route key */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', ['name' => '/v1/dragons/{id}/skills/{skill}', ...$attributes]);

        /** @When extracting only the named route attributes */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->route()->only(keys: ['id', 'skill']);

        /** @Then the resulting map is keyed by exactly the requested attributes */
        self::assertSame(['id', 'skill'], array_keys($actual));

        /** @And each requested key resolves to its typed Attribute value */
        self::assertSame($attributes['id'], $actual['id']->toString());
        self::assertSame($attributes['skill'], $actual['skill']->toString());
    }

    public function testDecodeWhenAnIntegerIsAboveTheNativeRangeThenKeepsItsDigits(): void
    {
        /** @Given a server request with an integer above the native range */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/orders')
            ->withBody($this->factory->createStream('{"id":18446744073709551615}'));

        /** @When the integer is read */
        $id = Request::from(request: $serverRequest)->decode()->body()->get(key: 'id');

        /** @Then its text keeps every digit */
        self::assertSame('18446744073709551615', $id->toString());

        /** @And it has no integer form */
        self::assertSame(0, $id->toInteger());
    }

    public function testDecodeWhenEmptyStreamAndNonArrayParsedBodyThenReturnsEmpty(): void
    {
        /** @Given an empty stream and a non-array parsed body */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com')
            ->withBody($this->factory->createStream(''))
            ->withParsedBody(null);

        /** @When decoding */
        $decoded = Request::from(request: $serverRequest)->decode();

        /** @Then the body gracefully returns an empty array */
        self::assertSame([], $decoded->body()->toArray());
    }

    public function testBodyOrFailWhenTheDecoderFailsThenItsFailureIsThePreviousOne(): void
    {
        /** @Given a server request whose JSON was truncated */
        $serverRequest = new ServerRequest(method: 'POST', uri: 'https://api.example.com/dragons')
            ->withBody($this->factory->createStream('{"name":"Hydra"'));

        try {
            /** @When the body is read strictly */
            Request::from(request: $serverRequest)->bodyOrFail();
            self::fail('RequestBodyIsNotJson was expected.');
        } catch (RequestBodyIsNotJson $exception) {
            /** @Then the failure of the decoder is preserved */
            self::assertInstanceOf(JsonException::class, $exception->getPrevious());
        }
    }

    public function testDecodeWhenNoRouteAttributesGivenThenSafeDefaultsAreReturned(): void
    {
        /** @Given a server request with no route attributes at all */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com');

        /** @When decoding any route attribute */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then safe defaults are returned */
        self::assertSame(0, $route->get(key: 'id')->toInteger());
        self::assertSame('', $route->get(key: 'name')->toString());
        self::assertSame(0.00, $route->get(key: 'weight')->toFloat());
        self::assertFalse($route->get(key: 'active')->toBoolean());
        self::assertSame([], $route->get(key: 'tags')->toArray());
    }

    public function testDecodeWhenParsedBodyPresentAndStreamEmptyThenUsesParsedBody(): void
    {
        /** @Given a payload already parsed by the framework */
        $payload = [
            'id'           => PHP_INT_MAX,
            'name'         => 'Drakengard Firestorm',
            'type'         => 'Dragon',
            'weight'       => 6000.00,
            'skills'       => ['Fire Breath', 'Flight', 'Regeneration'],
            'is_legendary' => true
        ];

        $serverRequest = (new ServerRequest(method: 'POST', uri: 'https://api.example.com'))
            ->withBody($this->factory->createStream(''))
            ->withParsedBody($payload);

        /** @When decoding the body */
        $actual = Request::from(request: $serverRequest)->decode()->body();

        /** @Then the parsed body is exposed */
        self::assertSame($payload, $actual->toArray());
        self::assertSame($payload['id'], $actual->get(key: 'id')->toInteger());
        self::assertSame($payload['weight'], $actual->get(key: 'weight')->toFloat());
        self::assertSame($payload['is_legendary'], $actual->get(key: 'is_legendary')->toBoolean());
    }

    public function testDecodeWhenRouteObjectExposesMethodAndPropertyThenMethodWins(): void
    {
        /** @Given a route object exposing both getArguments() and a public $arguments property */
        $routeObject = new class {
            public array $arguments = ['id' => '99', 'source' => 'property'];

            public function getArguments(): array
            {
                return ['id' => '42', 'source' => 'method'];
            }
        };

        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', $routeObject);

        /** @When decoding the route */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then the method wins over the property */
        self::assertSame('42', $route->get(key: 'id')->toString());
        self::assertSame('method', $route->get(key: 'source')->toString());
    }

    public function testDecodeWhenMezzioStyleRouteResultGivenThenResolvesMatchedParams(): void
    {
        /** @Given a Mezzio-style route result object that uses getMatchedParams() */
        $routeResult = new class {
            public function getMatchedParams(): array
            {
                return ['id' => '99', 'slug' => 'fire-dragon'];
            }
        };

        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withAttribute('routeResult', $routeResult);

        /** @When decoding using the known-attribute scan */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then the params resolve correctly */
        self::assertSame('99', $route->get(key: 'id')->toString());
        self::assertSame('fire-dragon', $route->get(key: 'slug')->toString());
    }

    public function testUriWhenTheFirstRouteParametersLackTheKeyThenTheNextOnesAreIgnored(): void
    {
        /** @Given a server request with parameters under two known attributes */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('_route_params', ['id' => '42'])
            ->withAttribute('route', ['slug' => 'fire-dragon']);

        /** @When a parameter that only the second one has is read */
        $slug = Request::from(request: $serverRequest)->uri()->route()->get(key: 'slug');

        /** @Then it is absent */
        self::assertSame('', $slug->toString());
    }

    public function testDecodeWhenSymfonyStyleRouteParamsGivenThenResolvesWithExplicitName(): void
    {
        /** @Given Symfony stores route params under _route_params */
        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withAttribute('_route_params', ['id' => '7', 'category' => 'legendary']);

        /** @When decoding with the custom route attribute name */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route(name: '_route_params');

        /** @Then the params resolve correctly */
        self::assertSame('7', $route->get(key: 'id')->toString());
        self::assertSame('legendary', $route->get(key: 'category')->toString());
    }

    #[DataProvider('attributeConversionsProvider')]
    public function testDecodeWhenAttributeTypedConversionRequestedThenReturnsExpectedValue(
        string $key,
        mixed $value,
        string $method,
        mixed $expected
    ): void {
        /** @Given a route attribute with the provided value */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', ['name' => '/v1/dragons/{id}', $key => $value]);

        /** @When converting through the typed accessor */
        $actual = Request::from(request: $serverRequest)->decode()->uri()->route()->get(key: $key)->$method();

        /** @Then the converted value matches the expected one */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('routesReadThroughMagicMethods')]
    public function testUriWhenTheRouteExposesParametersThroughMagicMethodsThenResolvesThem(object $route): void
    {
        /** @Given a server request whose route answers for its hidden parameters */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', $route);

        /** @When the parameter is read */
        $id = Request::from(request: $serverRequest)->uri()->route()->get(key: 'id');

        /** @Then the parameter of the route is exposed */
        self::assertSame('from-route', $id->toString());
    }

    #[DataProvider('routesWithUnreadableMembers')]
    public function testUriWhenTheRouteHidesItsParametersThenTheAttributeWithThatNameIsUsed(object $route): void
    {
        /** @Given a server request whose route hides its parameters, and with the parameter as an attribute too */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', $route)
            ->withAttribute('id', 'from-attribute');

        /** @When the parameter is read */
        $id = Request::from(request: $serverRequest)->uri()->route()->get(key: 'id');

        /** @Then the attribute with its name is the one exposed */
        self::assertSame('from-attribute', $id->toString());
    }

    public function testUriWhenTheRouteParameterIsNullThenTheAttributeWithThatNameIsIgnored(): void
    {
        /** @Given a server request whose optional route parameter is null, and with an attribute of the same name */
        $serverRequest = new ServerRequest(method: 'GET', uri: 'https://api.example.com')
            ->withAttribute('__route__', ['page' => null])
            ->withAttribute('page', '7');

        /** @When the parameter is read */
        $page = Request::from(request: $serverRequest)->uri()->route()->get(key: 'page');

        /** @Then the null of the route is the one exposed */
        self::assertSame(0, $page->toInteger());
    }

    public function testDecodeWhenRouteObjectExposesNonArrayMethodAndPropertyThenFallsBackToEmpty(): void
    {
        /** @Given a route object whose matching method and property both return non-array values */
        $routeObject = new class {
            public string $arguments = 'not-an-array';

            public function getArguments(): string
            {
                return 'not-an-array';
            }
        };

        /** @And a server request carrying that object under the canonical route key */
        $serverRequest = (new ServerRequest(method: 'GET', uri: 'https://api.example.com'))
            ->withAttribute('__route__', $routeObject);

        /** @When decoding any route attribute */
        $route = Request::from(request: $serverRequest)->decode()->uri()->route();

        /** @Then safe defaults are returned because no array could be extracted */
        self::assertSame('', $route->get(key: 'id')->toString());
    }

    public static function formBodies(): array
    {
        return [
            'multipart parsed by the framework'     => [
                'content'     => "--b\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nHydra\r\n--b--",
                'fields'      => ['name' => 'Hydra'],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'multipart/form-data; boundary=b'
            ],
            'multipart that nothing parsed'         => [
                'content'     => "--b\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nHydra\r\n--b--",
                'fields'      => null,
                'expected'    => [],
                'contentType' => 'multipart/form-data; boundary=b'
            ],
            'URL-encoded parsed by the framework'   => [
                'content'     => 'name=Hydra&age=3',
                'fields'      => ['name' => 'Hydra', 'age' => '3'],
                'expected'    => ['name' => 'Hydra', 'age' => '3'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'URL-encoded with a NUL byte'           => [
                'content'     => "name=Hydra&note=a\0b&age=3",
                'fields'      => null,
                'expected'    => ['name' => 'Hydra', 'note' => "a\0b", 'age' => '3'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'URL-encoded that nothing parsed'       => [
                'content'     => 'name=Hydra+the+First&skills%5B%5D=Fire&skills%5B%5D=Flight',
                'fields'      => null,
                'expected'    => ['name' => 'Hydra the First', 'skills' => ['Fire', 'Flight']],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'URL-encoded with an empty parsed body' => [
                'content'     => 'name=Hydra',
                'fields'      => [],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'Application/X-WWW-Form-Urlencoded ; charset=UTF-8'
            ],
            'URL-encoded without a body'            => [
                'content'     => '',
                'fields'      => null,
                'expected'    => [],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'JSON declared as URL-encoded'          => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => ['{"name":"Hydra"}' => ''],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'URL-encoded that reads as a number'    => [
                'content'     => '42',
                'fields'      => null,
                'expected'    => [42 => ''],
                'contentType' => 'application/x-www-form-urlencoded'
            ]
        ];
    }

    public static function jsonBodies(): array
    {
        return [
            'JSON'                         => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => null,
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/json'
            ],
            'JSON list'                    => [
                'content'     => '["Fire","Flight"]',
                'fields'      => null,
                'expected'    => ['Fire', 'Flight'],
                'contentType' => 'application/json'
            ],
            'JSON without a type'          => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => null,
                'expected'    => ['name' => 'Hydra'],
                'contentType' => null
            ],
            'JSON declared as URL-encoded' => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => ['{"name":"Hydra"}' => ''],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'Empty body'                   => [
                'content'     => '',
                'fields'      => null,
                'expected'    => [],
                'contentType' => 'application/json'
            ],
            'JSON parsed by the framework' => [
                'content'     => '',
                'fields'      => ['name' => 'Hydra'],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/json'
            ],
            'Parsed JSON without a type'   => [
                'content'     => '',
                'fields'      => ['name' => 'Hydra'],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => null
            ]
        ];
    }

    public static function bodyReadings(): array
    {
        return [
            'body'       => ['read' => static fn(Request $request): Body => $request->body()],
            'decode'     => ['read' => static fn(Request $request): DecodedRequest => $request->decode()],
            'rawBody'    => ['read' => static fn(Request $request): string => $request->rawBody()],
            'jsonBody'   => ['read' => static fn(Request $request): Body => $request->jsonBody()],
            'bodyOrFail' => ['read' => static fn(Request $request): Body => $request->bodyOrFail()]
        ];
    }

    public static function cookieValues(): array
    {
        return [
            'Text'           => ['value' => 'abc123', 'text' => 'abc123', 'entries' => []],
            'Empty text'     => ['value' => '', 'text' => '', 'entries' => []],
            'Nested entries' => ['value' => ['id' => '7'], 'text' => '', 'entries' => ['id' => '7']]
        ];
    }

    public static function refusedForms(): array
    {
        return [
            'Multipart that nothing parsed'           => [
                'content'     => "--b\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nHydra\r\n--b--",
                'fields'      => null,
                'contentType' => 'multipart/form-data; boundary=b'
            ],
            'Multipart parsed by the framework'       => [
                'content'     => "--b\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nHydra\r\n--b--",
                'fields'      => ['name' => 'Hydra'],
                'contentType' => 'multipart/form-data; boundary=b'
            ],
            'Multipart whose content PHP consumed'    => [
                'content'     => '',
                'fields'      => ['name' => 'Hydra'],
                'contentType' => 'Multipart/Form-Data; boundary=b'
            ],
            'Multipart with a comma after the type'   => [
                'content'     => '',
                'fields'      => ['name' => 'Hydra'],
                'contentType' => 'multipart/form-data, text/plain; boundary=b'
            ],
            'URL-encoded that nothing parsed'         => [
                'content'     => 'name=Hydra',
                'fields'      => null,
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'URL-encoded parsed by the framework'     => [
                'content'     => 'name=Hydra',
                'fields'      => ['name' => 'Hydra'],
                'contentType' => 'application/x-www-form-urlencoded; charset=UTF-8'
            ],
            'URL-encoded parsed, without its content' => [
                'content'     => '',
                'fields'      => ['name' => 'Hydra'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'URL-encoded that reads as a number'      => [
                'content'     => '42',
                'fields'      => ['42' => ''],
                'contentType' => 'application/x-www-form-urlencoded'
            ]
        ];
    }

    public static function absentCookies(): array
    {
        return [
            'No cookies'           => ['cookies' => []],
            'Another cookie'       => ['cookies' => ['theme' => 'dark']],
            'Name in another case' => ['cookies' => ['Session' => 'abc123']]
        ];
    }

    public static function readableBodies(): array
    {
        return [
            'JSON'                              => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => null,
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/json'
            ],
            'JSON without a type'               => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => null,
                'expected'    => ['name' => 'Hydra'],
                'contentType' => null
            ],
            'JSON declared as URL-encoded'      => [
                'content'     => '{"name":"Hydra"}',
                'fields'      => ['{"name":"Hydra"}' => ''],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'Empty body'                        => [
                'content'     => '',
                'fields'      => null,
                'expected'    => [],
                'contentType' => 'application/json'
            ],
            'Empty body with parsed fields'     => [
                'content'     => '',
                'fields'      => ['name' => 'Hydra'],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/json'
            ],
            'URL-encoded that nothing parsed'   => [
                'content'     => 'name=Hydra',
                'fields'      => null,
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'application/x-www-form-urlencoded'
            ],
            'Multipart parsed by the framework' => [
                'content'     => "--b\r\nContent-Disposition: form-data; name=\"name\"\r\n\r\nHydra\r\n--b--",
                'fields'      => ['name' => 'Hydra'],
                'expected'    => ['name' => 'Hydra'],
                'contentType' => 'multipart/form-data; boundary=b'
            ]
        ];
    }

    public static function unreadableBodies(): array
    {
        return [
            'Null'                => ['content' => 'null'],
            'Number'              => ['content' => '42'],
            'HTML page'           => ['content' => '<h1>Bad gateway</h1>'],
            'Trailing comma'      => ['content' => '{"name":"Hydra",}'],
            'Truncated JSON'      => ['content' => '{"name":"Hydra"'],
            'Invalid UTF-8'       => ['content' => "{\"name\":\"\xE9\"}"],
            'Byte order mark'     => ['content' => "\u{FEFF}{\"name\":\"Hydra\"}"],
            'Nested too deeply'   => ['content' => sprintf('%s%s', str_repeat('[', 65), str_repeat(']', 65))],
            'Form without a type' => ['content' => 'name=Hydra']
        ];
    }

    public static function httpMethodsProvider(): array
    {
        return [
            'GET method'     => ['GET', Method::GET],
            'PUT method'     => ['PUT', Method::PUT],
            'POST method'    => ['POST', Method::POST],
            'HEAD method'    => ['HEAD', Method::HEAD],
            'PATCH method'   => ['PATCH', Method::PATCH],
            'QUERY method'   => ['QUERY', Method::QUERY],
            'TRACE method'   => ['TRACE', Method::TRACE],
            'DELETE method'  => ['DELETE', Method::DELETE],
            'OPTIONS method' => ['OPTIONS', Method::OPTIONS],
            'CONNECT method' => ['CONNECT', Method::CONNECT]
        ];
    }

    public static function routesWithUnreadableMembers(): array
    {
        return [
            'Private accessor'         => [
                'route' => new class {
                    public function getId(): string
                    {
                        return $this->getParams()['id'];
                    }

                    private function getParams(): array
                    {
                        return ['id' => 'from-route'];
                    }
                }
            ],
            'Private property'         => [
                'route' => new class {
                    private array $params = ['id' => 'from-route'];

                    public function getId(): string
                    {
                        return $this->params['id'];
                    }
                }
            ],
            'Uninitialized property'   => [
                'route' => new class {
                    public array $params;
                }
            ],
            'Undeclared magic members' => [
                'route' => new class {
                    public function __get(string $name): array
                    {
                        return ['id' => $name];
                    }

                    public function __call(string $name, array $arguments): array
                    {
                        return ['id' => $name, 'arguments' => $arguments];
                    }
                }
            ]
        ];
    }

    public static function attributeConversionsProvider(): array
    {
        return [
            'Float attribute conversion toString'                         => ['weight', 6000.00, 'toString', '6000'],
            'Float attribute conversion toInteger'                        => ['weight', 6000.00, 'toInteger', 6000],
            'Float attribute conversion toBoolean'                        => ['weight', 6000.00, 'toBoolean', true],
            'String attribute conversion toArray'                         => [
                'skills',
                '["Fire Breath", "Flight", "Regeneration"]',
                'toArray',
                []
            ],
            'String attribute conversion toFloat'                         => ['weight', '6000.00', 'toFloat', 6000.00],
            'String attribute conversion toInteger'                       => ['id', '123', 'toInteger', 123],
            'String attribute conversion toBoolean'                       => [
                'is_legendary',
                'true',
                'toBoolean',
                true
            ],
            'String with spaces conversion toInteger'                     => ['id', ' 12.9 ', 'toInteger', 12],
            'String without digits conversion toInteger'                  => ['id', 'dragon', 'toInteger', 0],
            'Largest integer as a string conversion toInteger'            => [
                'id',
                '9223372036854775807',
                'toInteger',
                PHP_INT_MAX
            ],
            'Lowest integer as a string conversion toInteger'             => [
                'id',
                '-9223372036854775808',
                'toInteger',
                PHP_INT_MIN
            ],
            'Integer above the native range conversion toInteger'         => [
                'id',
                '9223372036854775808',
                'toInteger',
                0
            ],
            'Integer below the native range conversion toInteger'         => [
                'id',
                '-9223372036854775809',
                'toInteger',
                0
            ],
            'Integer above the native range conversion toString'          => [
                'id',
                '9223372036854775808',
                'toString',
                '9223372036854775808'
            ],
            'Float above the native range conversion toInteger'           => ['id', 1.0E+30, 'toInteger', 0],
            'Float below the native range conversion toInteger'           => ['id', -1.0E+30, 'toInteger', 0],
            'Float just above the native range conversion toInteger'      => ['id', (2.0 ** 63), 'toInteger', 0],
            'Float just below the native range conversion toInteger'      => [
                'id',
                -9223372036854777856.0,
                'toInteger',
                0
            ],
            'Lowest integer as a float conversion toInteger'              => [
                'id',
                -9223372036854775808.0,
                'toInteger',
                PHP_INT_MIN
            ],
            'Float with many digits conversion toString'                  => [
                'amount',
                1234567890123.45,
                'toString',
                '1234567890123.45'
            ],
            'Float with decimals conversion toInteger'                    => ['amount', 12.9, 'toInteger', 12],
            'Float that a client computed conversion toInteger'           => [
                'amount',
                1998.9999999999998,
                'toInteger',
                1999
            ],
            'Text that a client computed conversion toInteger'            => [
                'amount',
                '1998.9999999999998',
                'toInteger',
                1998
            ],
            'Float with more digits than PHP writes conversion toInteger' => [
                'amount',
                123456789012345.95,
                'toInteger',
                123456789012345
            ],
            'Float with a large whole part conversion toString'           => [
                'amount',
                100000000000000.0,
                'toString',
                '100000000000000'
            ],
            'Float with an exponent conversion toString'                  => ['amount', 1.5E-7, 'toString', '1.5E-7'],
            'Float without an end conversion toString'                    => ['amount', INF, 'toString', 'INF'],
            'Integer attribute conversion toString'                       => ['id', 123, 'toString', '123'],
            'Integer attribute conversion toFloat'                        => ['id', 123, 'toFloat', 123.0],
            'Integer attribute conversion toBoolean'                      => ['id', 123, 'toBoolean', true],
            'Boolean attribute conversion toString'                       => ['is_legendary', true, 'toString', '1'],
            'Boolean attribute conversion toInteger'                      => ['is_legendary', true, 'toInteger', 1],
            'Boolean attribute conversion toFloat'                        => ['is_legendary', true, 'toFloat', 1.0],
            'Non-scalar attribute conversion toFloat defaults to 0.00'    => ['meta', ['x' => 1], 'toFloat', 0.00],
            'Non-scalar attribute conversion toInteger defaults to 0'     => ['meta', ['x' => 1], 'toInteger', 0],
            'Non-scalar attribute conversion toString defaults to empty'  => ['meta', ['x' => 1], 'toString', ''],
            'Non-scalar attribute conversion toBoolean defaults to false' => ['meta', ['x' => 1], 'toBoolean', false]
        ];
    }

    public static function routesReadThroughMagicMethods(): array
    {
        return [
            'Private accessor' => [
                'route' => new class {
                    private function getParams(): array
                    {
                        return ['id' => 'from-route'];
                    }

                    public function __call(string $name, array $arguments): array
                    {
                        return $this->{$name}(...$arguments);
                    }
                }
            ],
            'Private property' => [
                'route' => new class {
                    private array $params = ['id' => 'from-route'];

                    public function __get(string $name): array
                    {
                        return $name === 'params' ? $this->params : [];
                    }
                }
            ]
        ];
    }
}
