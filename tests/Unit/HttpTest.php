<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Test\TinyBlocks\Http\Models\Color;
use Test\TinyBlocks\Http\Models\Reference;
use Test\TinyBlocks\Http\Models\Status;
use Throwable;
use TinyBlocks\Http\BaseUrlSchemes;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\BaseUrlIsInvalid;
use TinyBlocks\Http\Exceptions\BaseUrlIsNotHttps;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\HttpRequestFailed;
use TinyBlocks\Http\Exceptions\HttpRequestInvalid;
use TinyBlocks\Http\Exceptions\MalformedPath;
use TinyBlocks\Http\Exceptions\TransportFailure;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\Method;
use TinyBlocks\Time\Instant;

final class HttpTest extends TestCase
{
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    public function testSendWhenBodyGivenThenSendsJsonPayload(): void
    {
        /** @Given a transport seeded with a 201 response */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 201),
                factory: $this->factory
            ))
            ->build();

        /** @When sending a request with a JSON body */
        $response = $http->send(
            request: Request::post(url: '/dragons', body: ['name' => 'Hydra'])
        );

        /** @Then the response code is correct */
        self::assertSame(Code::CREATED, $response->code());
    }

    public function testSendWhenQueryGivenThenAppendsAsRfc3986(): void
    {
        /** @Given a transport seeded with a 200 response */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @When sending a request with query parameters */
        $response = $http->send(
            request: Request::get(url: '/dragons', queryParameters: ['sort' => 'name', 'order' => 'asc'])
        );

        /** @Then the response code is correct */
        self::assertSame(Code::OK, $response->code());
    }

    #[DataProvider('usableBaseUrls')]
    public function testSendWhenBaseUrlIsUnusualThenStaysUnderIt(string $baseUrl, string $expected): void
    {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @When a request is sent under the base URL */
        Http::with(baseUrl: $baseUrl, transport: $transport)->send(request: Request::get(url: '/dragons'));

        /** @Then the base URL is kept as given */
        self::assertSame($expected, $transport->lastReceivedRequest()?->url());
    }

    public function testWithWhenHttpGivenThenAcceptsWithoutThrowing(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @When constructing Http with a valid http:// base URL */
        $http = Http::with(baseUrl: 'http://localhost:8080', transport: $transport);

        /** @Then an Http instance is returned without throwing */
        self::assertInstanceOf(Http::class, $http);
    }

    public function testSendWhenQueryCarriesObjectsThenNoneIsDropped(): void
    {
        /** @Given a client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http over it */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory)
        );

        /** @And a moment */
        $since = Instant::fromString(value: '2026-01-02T03:04:05+00:00');

        /** @When sending a request whose query carries it, and an enum without values */
        $http->send(
            request: Request::get(url: '/dragons', queryParameters: ['since' => $since, 'color' => Color::RED])
        );

        /** @Then both are in the query */
        self::assertNotNull($client->captured);
        self::assertSame('since=2026-01-02T03%3A04%3A05%2B00%3A00&color=RED', $client->captured->getUri()->getQuery());
    }

    #[DataProvider('urlsWithQueries')]
    public function testSendWhenUrlAlreadyHasPartsThenMergesTheQuery(string $url, string $expected): void
    {
        /** @Given a client that captures the request it is given */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http over it */
        $http = Http::with(baseUrl: 'https://api.example.com', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @When a request with query parameters is sent */
        $http->send(request: Request::get(url: $url, queryParameters: ['page' => 2, 'q' => 'fire breath']));

        /** @Then they are added to the query and before the fragment */
        self::assertSame($expected, (string)$client->captured?->getUri());
    }

    public function testWithWhenHttpsGivenThenAcceptsWithoutThrowing(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @When constructing Http with a valid https:// base URL */
        $http = Http::with(baseUrl: 'https://api.example.com', transport: $transport);

        /** @Then an Http instance is returned without throwing */
        self::assertInstanceOf(Http::class, $http);
    }

    public function testSendWhenQueryProvidedThenAppendsAsQueryString(): void
    {
        /** @Given an Http instance and a query payload */
        $client = CapturingClient::returningStatus(statusCode: 200);
        $http = Http::with(baseUrl: 'https://api.example.com', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @And a request with query parameters */
        $request = Request::get(url: '/dragons', queryParameters: ['sort' => 'name']);

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the composed URI includes the encoded query string */
        self::assertNotNull($client->captured);
        self::assertSame('https://api.example.com/dragons?sort=name', (string)$client->captured->getUri());
    }

    public function testSendWhenSchemePathGivenThenThrowsMalformedPath(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @Then MalformedPath is thrown */
        $this->expectException(MalformedPath::class);

        /** @When sending a request whose path contains a scheme */
        $http->send(request: Request::get(url: 'javascript:alert(1)'));
    }

    #[DataProvider('baseUrlsThatAreNotHttps')]
    public function testWithWhenOnlyHttpsAcceptedThenBaseUrlIsNotHttps(string $baseUrl, string $expected): void
    {
        /** @Given a transport */
        $transport = InMemoryTransport::with(responses: []);

        /** @Then an exception naming the base URL without its secrets is raised */
        $template = 'Base URL <%s> is not https. An http:// or empty base URL is refused when only https is accepted.';
        $this->expectException(BaseUrlIsNotHttps::class);
        $this->expectExceptionMessage(sprintf($template, $expected));

        /** @When an Http accepting https only is created with it */
        Http::with(baseUrl: $baseUrl, transport: $transport, baseUrlSchemes: BaseUrlSchemes::HTTPS_ONLY);
    }

    #[DataProvider('unusableBaseUrls')]
    public function testWithWhenBaseUrlCannotBeUsedThenBaseUrlIsInvalid(string $baseUrl, string $expected): void
    {
        /** @Given a transport */
        $transport = InMemoryTransport::with(responses: []);

        /** @Then an exception naming the base URL without its secrets is raised */
        $template = 'Base URL <%s> is invalid. Only an empty string and an http:// or https:// URL with a valid host '
            . 'and port and no fragment are accepted.';
        $this->expectException(BaseUrlIsInvalid::class);
        $this->expectExceptionMessage(sprintf($template, $expected));

        /** @When an Http is created with it */
        Http::with(baseUrl: $baseUrl, transport: $transport);
    }

    #[DataProvider('requestsWithoutTheJsonType')]
    public function testSendWhenHeaderIsRemovedThenNoDefaultBringsItBack(Request $request, array $expected): void
    {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http whose default headers have a Content-Type too */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: $transport,
            defaultHeaders: Headers::fromArray(entries: ['content-type' => 'application/xml', 'X-Trace' => 'abc'])
        );

        /** @When the request is sent */
        $http->send(request: $request);

        /** @Then only the headers that were not removed are sent */
        self::assertSame($expected, $transport->lastReceivedRequest()?->headers()->toArray());
    }

    public function testWithWhenFtpSchemeGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When constructing Http with an FTP base URL */
        Http::with(baseUrl: 'ftp://example.com', transport: $transport);
    }

    public function testSendWhenDefaultHeaderProvidedThenReachesTransport(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http instance carrying a default Authorization header */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory),
            defaultHeaders: Headers::fromArray(entries: ['Authorization' => 'Bearer token'])
        );

        /** @When sending a request that does not set that header */
        $http->send(request: Request::get(url: '/dragons'));

        /** @Then the default header reaches the transport */
        self::assertNotNull($client->captured);
        self::assertSame('Bearer token', $client->captured->getHeaderLine('Authorization'));
    }

    #[DataProvider('urlsUnderTheBaseUrl')]
    public function testSendWhenPathStaysUnderTheBaseUrlThenIsSentAsGiven(string $url, string $expected): void
    {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http over a base URL of two segments */
        $http = Http::with(baseUrl: 'https://api.example.com/tenants/42', transport: $transport);

        /** @When a request whose URL has dots is sent */
        $http->send(request: Request::get(url: $url));

        /** @Then the URL is added to the base URL without any change */
        self::assertSame($expected, $transport->lastReceivedRequest()?->url());
    }

    public function testWithWhenControlCharGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When constructing Http with a base URL containing a control character */
        Http::with(baseUrl: "https://api.example.com\x00", transport: $transport);
    }

    public function testWithWhenEmptyStringGivenThenAcceptsWithoutThrowing(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @When constructing Http with an empty base URL */
        $http = Http::with(baseUrl: '', transport: $transport);

        /** @Then an Http instance is returned without throwing */
        self::assertInstanceOf(Http::class, $http);
    }

    public function testWithWhenOnlyHttpsAcceptedThenAcceptsAnHttpsBaseUrl(): void
    {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http accepting https only */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: $transport,
            baseUrlSchemes: BaseUrlSchemes::HTTPS_ONLY
        );

        /** @When a request is sent */
        $http->send(request: Request::get(url: '/v1/items'));

        /** @Then the request leaves under the base URL */
        self::assertSame('https://api.example.com/v1/items', $transport->lastReceivedRequest()?->url());
    }

    public function testSendWhenBaseUrlEmptyAndPathGoesUpThenUsesPathDirectly(): void
    {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http without a base URL to leave */
        $http = Http::with(baseUrl: '', transport: $transport);

        /** @When a request whose path goes up is sent */
        $http->send(request: Request::get(url: '../dragons'));

        /** @Then the URL is the path as given */
        self::assertSame('../dragons', $transport->lastReceivedRequest()?->url());
    }

    public function testSendWhenControlCharsInPathGivenThenThrowsMalformedPath(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @Then MalformedPath is thrown */
        $this->expectException(MalformedPath::class);

        /** @When sending a request whose path contains control characters */
        $http->send(request: Request::get(url: "/dragons\x00/evil"));
    }

    public function testSendWhenDefaultHeaderMatchesJsonDefaultThenDefaultWins(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http instance whose default Content-Type differs from the JSON default */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory),
            defaultHeaders: Headers::fromArray(entries: ['Content-Type' => 'application/xml'])
        );

        /** @When sending a request that does not set Content-Type */
        $http->send(request: Request::get(url: '/dragons'));

        /** @Then the default Content-Type wins while the JSON Accept default still applies */
        self::assertNotNull($client->captured);
        self::assertSame('application/xml', $client->captured->getHeaderLine('Content-Type'));
        self::assertSame('application/json', $client->captured->getHeaderLine('Accept'));
    }

    public function testSendWhenEmptyQueryArrayGivenThenNoTrailingQuestionMark(): void
    {
        /** @Given an Http instance and an empty query array */
        $client = CapturingClient::returningStatus(statusCode: 200);
        $http = Http::with(baseUrl: 'https://api.example.com', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @And a request with an empty query array */
        $request = Request::get(url: '/dragons', queryParameters: []);

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the composed URI has no trailing question mark */
        self::assertNotNull($client->captured);
        self::assertSame('https://api.example.com/dragons', (string)$client->captured->getUri());
    }

    public function testSendWhenEveryQueryParameterIsNullThenTheUrlIsUnchanged(): void
    {
        /** @Given a client that captures the request it is given */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http over it */
        $http = Http::with(baseUrl: 'https://api.example.com', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @When a request whose query parameters are all null is sent */
        $http->send(request: Request::get(url: '/dragons?page=1', queryParameters: ['cursor' => null]));

        /** @Then nothing is added to the URL */
        self::assertSame('https://api.example.com/dragons?page=1', (string)$client->captured?->getUri());
    }

    #[DataProvider('urlsAboveTheBaseUrl')]
    public function testSendWhenPathGoesAboveTheBaseUrlThenThrowsMalformedPath(string $url): void
    {
        /** @Given an Http over a base URL of two segments */
        $http = Http::with(
            baseUrl: 'https://api.example.com/tenants/42',
            transport: InMemoryTransport::with(responses: [Response::with(code: Code::OK)])
        );

        /** @Then an exception naming the path is raised */
        $this->expectException(MalformedPath::class);
        $this->expectExceptionMessage(sprintf('Path "%s" is malformed', $url));

        /** @When a request whose path goes above the base URL is sent */
        $http->send(request: Request::get(url: $url));
    }

    public function testWithWhenJavascriptSchemeGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When constructing Http with a javascript: scheme base URL */
        Http::with(baseUrl: 'javascript:alert(1)', transport: $transport);
    }

    public function testWithWhenProtocolRelativeGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given a transport seeded with a response */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: $this->factory
        );

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When constructing Http with a protocol-relative base URL */
        Http::with(baseUrl: '//host', transport: $transport);
    }

    public function testSendWhenNetworkExceptionRaisedThenPreservesPreviousChain(): void
    {
        /** @Given a network exception */
        $networkException = new PsrNetworkException('timeout');

        /** @And an Http instance with a transport that throws it */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: ThrowingClient::throwing(exception: $networkException),
                factory: $this->factory
            ))
            ->build();

        /** @When sending the request */
        try {
            $http->send(request: Request::get(url: '/dragons'));
            self::fail('HttpNetworkFailed was expected.');
        } catch (HttpNetworkFailed $exception) {
            /** @Then the previous exception is preserved in the chain */
            self::assertSame($networkException, $exception->getPrevious());
        }
    }

    public function testSendWhenNoPathParametersGivenThenTheBracesAreSentAsGiven(): void
    {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http over it */
        $http = Http::with(baseUrl: 'https://api.example.com', transport: $transport);

        /** @When a request whose URL has braces is sent without path parameters */
        $http->send(request: Request::get(url: '/users/{userId}'));

        /** @Then the URL is not changed */
        self::assertSame('https://api.example.com/users/{userId}', $transport->lastReceivedRequest()?->url());
    }

    public function testSendWhenPerRequestHeaderMatchesDefaultThenPerRequestWins(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http instance carrying a default Authorization header */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory),
            defaultHeaders: Headers::fromArray(entries: ['Authorization' => 'Bearer default'])
        );

        /** @And a request setting its own Authorization header */
        $request = Request::get(
            url: '/dragons',
            headers: Headers::fromArray(entries: ['Authorization' => 'Bearer per-request'])
        );

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the per-request header wins over the default */
        self::assertNotNull($client->captured);
        self::assertSame('Bearer per-request', $client->captured->getHeaderLine('Authorization'));
    }

    public function testSendWhenProtocolRelativePathGivenThenThrowsMalformedPath(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @Then MalformedPath is thrown without invoking the transport */
        $this->expectException(MalformedPath::class);

        /** @When sending a request whose path is protocol-relative */
        $http->send(request: Request::get(url: '//evil.example.com/attack'));
    }

    #[DataProvider('failureTexts')]
    public function testSendWhenTheClientFailsThenTheReasonCarriesNoSecretOfAUrl(string $text, string $expected): void
    {
        /** @Given an Http over a client that fails with the text */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(
                client: ThrowingClient::throwing(exception: new PsrNetworkException($text)),
                factory: $this->factory
            )
        );

        try {
            /** @When a request is sent */
            $http->send(request: Request::get(url: '/dragons'));
            self::fail('HttpNetworkFailed was expected.');
        } catch (HttpNetworkFailed $exception) {
            /** @Then the reason keeps the text without the secret */
            self::assertSame($expected, $exception->reason());
        }
    }

    #[DataProvider('requestsWithTheirHeaders')]
    public function testSendWhenNoDefaultHeadersGivenThenTheJsonTypeFollowsTheBody(
        Request $request,
        array $expected
    ): void {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http without default headers */
        $http = Http::with(baseUrl: 'https://api.example.com', transport: $transport);

        /** @When the request is sent */
        $http->send(request: $request);

        /** @Then the type of the body is sent only when there is a body to describe */
        self::assertSame($expected, $transport->lastReceivedRequest()?->headers()->toArray());
    }

    public function testSendWhenPerRequestContentTypeGivenThenOverridesJsonDefault(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http instance without default headers */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory)
        );

        /** @And a request setting its own Content-Type */
        $request = Request::post(
            url: '/dragons',
            body: ['name' => 'Hydra'],
            headers: Headers::fromArray(entries: ['Content-Type' => 'application/xml'])
        );

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the per-request Content-Type overrides the JSON default */
        self::assertNotNull($client->captured);
        self::assertSame('application/xml', $client->captured->getHeaderLine('Content-Type'));
    }

    public function testSendWhenBaseUrlEmptyAndRelativePathGivenThenUsesPathDirectly(): void
    {
        /** @Given an Http instance with an empty base URL */
        $client = CapturingClient::returningStatus(statusCode: 200);
        $http = Http::with(baseUrl: '', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @And a request with a relative path */
        $request = Request::get(url: '/dragons');

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the PSR-7 request URI is the path as-is */
        self::assertNotNull($client->captured);
        self::assertSame('/dragons', (string)$client->captured->getUri());
    }

    public function testSendWhenPathGoesAboveTheBaseUrlThenThePreviousTellsTheReason(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::with(
            baseUrl: 'https://api.example.com/v1',
            transport: InMemoryTransport::with(responses: [])
        );

        try {
            /** @When a request whose path goes above the base URL is sent */
            $http->send(request: Request::get(url: '/../admin?token=SECRET'));
            self::fail('MalformedPath was expected.');
        } catch (MalformedPath $exception) {
            /** @Then the previous exception tells the reason without the query */
            self::assertSame(
                'Path "/../admin" must not go above the base URL.',
                $exception->getPrevious()?->getMessage()
            );
        }
    }

    #[DataProvider('expandedPaths')]
    public function testSendWhenPathParametersGivenThenWritesThemInTheirPlaceholders(
        string $url,
        array $pathParameters,
        string $expected
    ): void {
        /** @Given a transport that keeps the requests it receives */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http over it */
        $http = Http::with(baseUrl: 'https://api.example.com/v1', transport: $transport);

        /** @When a request with path parameters is sent */
        $http->send(request: Request::get(url: $url)->withPathParameters(pathParameters: $pathParameters));

        /** @Then each value is one encoded piece of the path */
        self::assertSame($expected, $transport->lastReceivedRequest()?->url());

        /** @And the request received is a resolved one */
        self::assertNull($transport->lastReceivedRequest()->pathParameters());
    }

    public function testSendWhenSchemePathGivenThenMalformedPathExposesOffendingPath(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @And a request whose path contains a scheme */
        $request = Request::get(url: 'https://attacker.com/steal');

        try {
            /** @When sending the request */
            $http->send(request: $request);
        } catch (MalformedPath $exception) {
            /** @Then the exception exposes the offending path */
            self::assertSame('https://attacker.com/steal', $exception->path());
        }
    }

    public function testSendWhenTransportRespondsThenReturnsResponseWithMatchingCode(): void
    {
        /** @Given a transport seeded with a 200 response */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @When sending a valid request */
        $response = $http->send(request: Request::get(url: '/dragons'));

        /** @Then the response code is correct */
        self::assertSame(Code::OK, $response->code());
    }

    public function testSendWhenSchemePathGivenThenChainsPathContainsSchemeAsPrevious(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @And a request whose path contains a scheme */
        $request = Request::get(url: 'https://attacker.com/steal');

        /** @When sending the request */
        try {
            $http->send(request: $request);
            self::fail('MalformedPath was expected.');
        } catch (MalformedPath $exception) {
            /** @Then the previous exception carries the offending path and a scheme-related reason */
            $previous = $exception->getPrevious();
            self::assertNotNull($previous);
            self::assertStringContainsString('https://attacker.com/steal', $previous->getMessage());
            self::assertStringContainsString('scheme', $previous->getMessage());
        }
    }

    public function testSendWhenClientRaisesNetworkExceptionThenThrowsHttpNetworkFailed(): void
    {
        /** @Given a PSR-18 client that throws NetworkExceptionInterface */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: ThrowingClient::throwing(exception: new PsrNetworkException('connection refused')),
                factory: $this->factory
            ))
            ->build();

        /** @Then HttpNetworkFailed is thrown */
        $this->expectException(HttpNetworkFailed::class);

        /** @When sending the request */
        $http->send(request: Request::get(url: '/dragons'));
    }

    public function testSendWhenGenericClientExceptionRaisedThenThrowsHttpRequestFailed(): void
    {
        /** @Given a PSR-18 client that throws a generic ClientExceptionInterface */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: ThrowingClient::throwing(exception: new PsrClientException('generic failure')),
                factory: $this->factory
            ))
            ->build();

        /** @Then HttpRequestFailed is thrown */
        $this->expectException(HttpRequestFailed::class);

        /** @When sending the request */
        $http->send(request: Request::get(url: '/dragons'));
    }

    public function testSendWhenClientRaisesRequestExceptionThenThrowsHttpRequestInvalid(): void
    {
        /** @Given a PSR-18 client that throws RequestExceptionInterface */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: ThrowingClient::throwing(exception: new PsrRequestException('bad request')),
                factory: $this->factory
            ))
            ->build();

        /** @Then HttpRequestInvalid is thrown */
        $this->expectException(HttpRequestInvalid::class);

        /** @When sending the request */
        $http->send(request: Request::get(url: '/dragons'));
    }

    #[DataProvider('transportFailures')]
    public function testSendWhenTheRequestFailsThenTheMessageCarriesNoCredentialOfTheUrl(Throwable $failure): void
    {
        /** @Given an Http whose base URL carries credentials, over a client that fails naming the whole URL */
        $http = Http::with(
            baseUrl: 'https://user:PASSWORD@api.example.com',
            transport: NetworkTransport::with(
                client: ThrowingClient::throwing(exception: $failure),
                factory: $this->factory
            )
        );

        try {
            /** @When a request with a secret in its query is sent */
            $http->send(request: Request::get(url: '/dragons', queryParameters: ['api_key' => 'SECRET']));
            self::fail('TransportFailure was expected.');
        } catch (TransportFailure $exception) {
            /** @Then the message names the request without the user info and the query */
            self::assertStringContainsString('GET https://api.example.com/dragons', $exception->getMessage());
            self::assertStringNotContainsString('PASSWORD', $exception->getMessage());
            self::assertStringNotContainsString('SECRET', $exception->getMessage());

            /** @And the URL stays complete for the caller that asks for it */
            self::assertSame(
                'https://user:PASSWORD@api.example.com/dragons?api_key=SECRET',
                $exception->url()
            );
        }
    }

    public function testSendWhenBaseUrlEndsWithSlashAndPathLeadsWithSlashThenNoDoubleSlash(): void
    {
        /** @Given a transport seeded with a 200 response and a base URL ending in slash */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com/')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @When sending a request whose path starts with a slash */
        $response = $http->send(request: Request::get(url: '/dragons'));

        /** @Then the response is returned without double slash in the URL */
        self::assertSame(Code::OK, $response->code());
    }

    public function testSendWhenTheTransportNamesItsParameterDifferentlyThenReceivesTheRequest(): void
    {
        /** @Given a transport whose parameter has a name of its own */
        $transport = new class implements Transport {
            public function send(Request $outbound): Response
            {
                return Response::withContent(code: Code::OK, content: $outbound->url());
            }
        };

        /** @When a request is sent through it */
        $response = Http::with(baseUrl: 'https://api.example.com', transport: $transport)
            ->send(request: Request::get(url: '/dragons'));

        /** @Then the transport receives the resolved request */
        self::assertSame('https://api.example.com/dragons', $response->content());
    }

    #[DataProvider('refusedPathParameters')]
    public function testSendWhenPathParametersDoNotFitThenThrowsMalformedPathWithoutTheirValues(
        string $url,
        string $reason,
        array $pathParameters
    ): void {
        /** @Given an Http over a base URL */
        $http = Http::with(
            baseUrl: 'https://api.example.com/v1',
            transport: InMemoryTransport::with(responses: [Response::with(code: Code::OK)])
        );

        try {
            /** @When a request with those path parameters is sent */
            $http->send(request: Request::get(url: $url)->withPathParameters(pathParameters: $pathParameters));
            self::fail('MalformedPath was expected.');
        } catch (MalformedPath $exception) {
            /** @Then the exception exposes the URL with its placeholders */
            self::assertSame($url, $exception->path());

            /** @And the previous exception tells the reason */
            self::assertSame($reason, $exception->getPrevious()?->getMessage());
        }
    }

    public function testSendWhenControlCharPathGivenThenChainsPathContainsControlCharsAsPrevious(): void
    {
        /** @Given an Http instance with a base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(
                client: CapturingClient::returningStatus(statusCode: 200),
                factory: $this->factory
            ))
            ->build();

        /** @And a request whose path contains a control character */
        $request = Request::get(url: "/dragons\x00/evil");

        /** @When sending the request */
        try {
            $http->send(request: $request);
            self::fail('MalformedPath was expected.');
        } catch (MalformedPath $exception) {
            /** @Then the previous exception carries the offending path and a control-character reason */
            $previous = $exception->getPrevious();
            self::assertNotNull($previous);
            self::assertStringContainsString('/dragons\x00/evil', $previous->getMessage());
            self::assertStringContainsString('control characters', $previous->getMessage());
        }
    }

    public function testSendWhenBaseUrlEndsWithSlashAndPathLeadsWithSlashThenSingleSlashJoinsThem(): void
    {
        /** @Given an Http instance with a trailing slash on the base URL */
        $client = CapturingClient::returningStatus(statusCode: 200);
        $http = Http::with(baseUrl: 'https://api.example.com/', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @And a request whose path starts with a slash */
        $request = Request::get(url: '/dragons');

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the composed URI joins them with exactly one slash */
        self::assertNotNull($client->captured);
        self::assertSame('https://api.example.com/dragons', (string)$client->captured->getUri());
    }

    public function testSendWhenCustomTransportRaisesNetworkFailureThenExceptionCarriesRequestContext(): void
    {
        /** @Given a custom transport that wraps a non-PSR network error and re-raises via the documented factory */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: FailingTransport::raisingNetworkFailure(
                reason: 'DNS resolution failed.',
                cause: new RuntimeException('curl: getaddrinfo')
            )
        );

        try {
            /** @When sending a request through the custom transport */
            $http->send(request: Request::head(url: '/dragons'));
            self::fail('HttpNetworkFailed was expected.');
        } catch (HttpNetworkFailed $exception) {
            /** @Then the exception carries the originating URL, method, and reason */
            self::assertSame('https://api.example.com/dragons', $exception->url());
            self::assertSame(Method::HEAD, $exception->method());
            self::assertSame('DNS resolution failed.', $exception->reason());
        }
    }

    public function testSendWhenCustomTransportRaisesRequestFailureThenExceptionCarriesRequestContext(): void
    {
        /** @Given a custom transport that maps an upstream cURL error to HttpRequestFailed */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: FailingTransport::raisingRequestFailure(
                reason: 'cURL handle exhausted retries.',
                cause: new RuntimeException('curl: too many retries')
            )
        );

        try {
            /** @When sending a request through the custom transport */
            $http->send(request: Request::put(url: '/dragons'));
            self::fail('HttpRequestFailed was expected.');
        } catch (HttpRequestFailed $exception) {
            /** @Then the exception carries the originating URL, method, and reason */
            self::assertSame('https://api.example.com/dragons', $exception->url());
            self::assertSame(Method::PUT, $exception->method());
            self::assertSame('cURL handle exhausted retries.', $exception->reason());
        }
    }

    public function testSendWhenCustomTransportRaisesRequestInvalidThenExceptionCarriesRequestContext(): void
    {
        /** @Given a custom transport that maps an upstream validation error to HttpRequestInvalid */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: FailingTransport::raisingRequestInvalid(
                reason: 'Upstream validator rejected the payload.',
                cause: new RuntimeException('validator: required field missing')
            )
        );

        try {
            /** @When sending a request through the custom transport */
            $http->send(request: Request::patch(url: '/dragons'));
            self::fail('HttpRequestInvalid was expected.');
        } catch (HttpRequestInvalid $exception) {
            /** @Then the exception carries the originating URL, method, and reason */
            self::assertSame('https://api.example.com/dragons', $exception->url());
            self::assertSame(Method::PATCH, $exception->method());
            self::assertSame('Upstream validator rejected the payload.', $exception->reason());
        }
    }

    public function testSendWhenBaseUrlWithoutTrailingSlashAndPathWithoutLeadingSlashThenJoinsWithSingleSlash(): void
    {
        /** @Given an Http instance without trailing slash on the base URL */
        $client = CapturingClient::returningStatus(statusCode: 200);
        $http = Http::with(baseUrl: 'https://api.example.com', transport: NetworkTransport::with(
            client: $client,
            factory: $this->factory
        ));

        /** @And a request whose path lacks a leading slash */
        $request = Request::get(url: 'dragons');

        /** @When sending the request */
        $http->send(request: $request);

        /** @Then the composed URI joins them with exactly one slash */
        self::assertNotNull($client->captured);
        self::assertSame('https://api.example.com/dragons', (string)$client->captured->getUri());
    }

    public static function failureTexts(): array
    {
        return [
            'no URL'                 => ['connection refused', 'connection refused'],
            'a question'             => ['Is the host up? No.', 'Is the host up? No.'],
            'several URLs'           => [
                'from https://user:SECRET@a.test/v1?k=SECRET to https://b.test/v2?k=SECRET failed',
                'from https://a.test/v1 to https://b.test/v2 failed'
            ],
            'a URL without a scheme' => ['refused //user:SECRET@a.test/v1', 'refused //a.test/v1'],
            'a path with a query'    => ['refused /v1?api_key=SECRET&k=SECRET after 3 s', 'refused /v1 after 3 s'],
            'a URL with backslashes' => ['refused https:\\\\user:SECRET@a.test', 'refused https:\\\\a.test']
        ];
    }

    public static function expandedPaths(): array
    {
        return [
            'no placeholder'           => ['/users', [], 'https://api.example.com/v1/users'],
            'a text with a slash'      => [
                '/users/{userId}/cards',
                ['userId' => '../accounts/7'],
                'https://api.example.com/v1/users/..%2Faccounts%2F7/cards'
            ],
            'every kind of value'      => [
                '/{0}/{id}/{active}/{rate}/{code}',
                ['7', 'id' => 42, 'active' => true, 'rate' => 1234567890123.45, 'code' => new Reference(code: 'a b')],
                'https://api.example.com/v1/7/42/1/1234567890123.45/a%20b'
            ],
            'an enum with values'      => ['/{status}', ['status' => Status::PAID], 'https://api.example.com/v1/1'],
            'a repeated placeholder'   => ['/{id}/{id}', ['id' => 'a?b'], 'https://api.example.com/v1/a%3Fb/a%3Fb'],
            'encoded dots in a value'  => ['/{id}', ['id' => '%2e%2e'], 'https://api.example.com/v1/%252e%252e'],
            'braces after the path'    => [
                '/{id}?filter={id}#{id}',
                ['id' => '7'],
                'https://api.example.com/v1/7?filter={id}#{id}'
            ],
            'a placeholder in a value' => [
                '/{first}/{second}',
                ['first' => '{second}', 'second' => 'b'],
                'https://api.example.com/v1/%7Bsecond%7D/b'
            ]
        ];
    }

    public static function usableBaseUrls(): array
    {
        return [
            'a port zero'            => ['http://localhost:0', 'http://localhost:0/dragons'],
            'an IPv6 address'        => ['http://[::1]:8080', 'http://[::1]:8080/dragons'],
            'an underscore'          => ['http://my_service:8080/v1/', 'http://my_service:8080/v1/dragons'],
            'a name not in ASCII'    => ['https://münchen.example', 'https://münchen.example/dragons'],
            'a password with an at'  => ['https://user:p@ss@api.test', 'https://user:p@ss@api.test/dragons'],
            'a query'                => ['https://api.test/?route=', 'https://api.test/?route=/dragons'],
            'a path with a space'    => ['https://api.test/my api', 'https://api.test/my api/dragons'],
            'a scheme in upper case' => ['HTTPS://api.test', 'HTTPS://api.test/dragons']
        ];
    }

    public static function urlsWithQueries(): array
    {
        return [
            'nothing'                => [
                'url'      => '/dragons',
                'expected' => 'https://api.example.com/dragons?page=2&q=fire%20breath'
            ],
            'a query'                => [
                'url'      => '/dragons?sort=name',
                'expected' => 'https://api.example.com/dragons?sort=name&page=2&q=fire%20breath'
            ],
            'a fragment'             => [
                'url'      => '/dragons#top?x',
                'expected' => 'https://api.example.com/dragons?page=2&q=fire%20breath#top?x'
            ],
            'an empty query'         => [
                'url'      => '/dragons?',
                'expected' => 'https://api.example.com/dragons?page=2&q=fire%20breath'
            ],
            'a query left open'      => [
                'url'      => '/dragons?sort=name&',
                'expected' => 'https://api.example.com/dragons?sort=name&page=2&q=fire%20breath'
            ],
            'a query and a fragment' => [
                'url'      => '/dragons?sort=name#top',
                'expected' => 'https://api.example.com/dragons?sort=name&page=2&q=fire%20breath#top'
            ]
        ];
    }

    public static function unusableBaseUrls(): array
    {
        return [
            'a fragment'          => ['https://api.test/v1#SECRET', 'https://api.test/v1'],
            'an empty fragment'   => ['https://api.test/v1#', 'https://api.test/v1'],
            'no host'             => ['https://', 'https://'],
            'no host, a path'     => ['https:///v1', 'https:///v1'],
            'no host, a query'    => ['https://?token=SECRET', 'https://'],
            'no host, a port'     => ['https://:8080', 'https://:8080'],
            'a port out of range' => ['https://user:SECRET@api.test:99999', 'https://api.test:99999'],
            'a space in the host' => ['https://api test/v1', 'https://api test/v1'],
            'a space at the end'  => ['https://api.test ', 'https://api.test ']
        ];
    }

    public static function transportFailures(): array
    {
        $message = 'refused https://user:PASSWORD@api.example.com/dragons?api_key=SECRET';

        return [
            'client failure'  => [new PsrClientException($message)],
            'network failure' => [new PsrNetworkException($message)],
            'request failure' => [new PsrRequestException($message)]
        ];
    }

    public static function urlsAboveTheBaseUrl(): array
    {
        return [
            'one parent'                      => ['..'],
            'a parent first'                  => ['/../7/orders'],
            'a parent without a slash'        => ['../7/orders'],
            'one parent too many'             => ['/orders/../../7'],
            'a parent after an empty segment' => ['/orders//../../7'],
            'a parent after a dot'            => ['/./../7'],
            'a parent encoded'                => ['/%2e%2E/7'],
            'a parent half encoded'           => ['/orders/.%2e/%2E./7'],
            'up and back under the base'      => ['/../42/orders']
        ];
    }

    public static function urlsUnderTheBaseUrl(): array
    {
        $base = 'https://api.example.com/tenants/42';

        return [
            'a parent inside'          => ['/orders/../items', sprintf('%s/orders/../items', $base)],
            'a parent up to the base'  => ['/orders/..', sprintf('%s/orders/..', $base)],
            'an encoded parent inside' => ['/orders/%2e%2e/items', sprintf('%s/orders/%%2e%%2e/items', $base)],
            'a parent in the query'    => ['/orders?next=../../x', sprintf('%s/orders?next=../../x', $base)],
            'a parent in the fragment' => ['/orders#/../../x', sprintf('%s/orders#/../../x', $base)],
            'an encoded slash'         => ['/..%2F..%2Fx', sprintf('%s/..%%2F..%%2Fx', $base)],
            'three dots'               => ['/...', sprintf('%s/...', $base)],
            'dots inside a segment'    => ['/a..b', sprintf('%s/a..b', $base)]
        ];
    }

    public static function refusedPathParameters(): array
    {
        return [
            'one dot'                  => [
                '/users/{userId}?token=SECRET',
                'Path "/users/{userId}" needs a text other than "." and ".." for its parameter "userId".',
                ['userId' => '.']
            ],
            'two dots'                 => [
                '/users/{userId}',
                'Path "/users/{userId}" needs a text other than "." and ".." for its parameter "userId".',
                ['userId' => '..']
            ],
            'a list'                   => [
                '/users/{0}',
                'Path "/users/{0}" needs a text other than "." and ".." for its parameter "0".',
                [['SECRET']]
            ],
            'an empty value'           => [
                '/users/{userId}',
                'Path "/users/{userId}" needs a text other than "." and ".." for its parameter "userId".',
                ['userId' => '']
            ],
            'an enum without values'   => [
                '/users/{userId}',
                'Path "/users/{userId}" needs a text other than "." and ".." for its parameter "userId".',
                ['userId' => Color::RED]
            ],
            'a URL with a scheme'      => [
                'https://api.example.com/{userId}',
                'Path "https://api.example.com/{userId}" must not contain a scheme or be protocol-relative.',
                ['userId' => 'SECRET']
            ],
            'a control character'      => [
                "/users/{userId}/\t",
                'Path "/users/{userId}/\x09" must not contain control characters.',
                ['userId' => 'SECRET']
            ],
            'a URL above the base URL' => [
                '/../{userId}',
                'Path "/../{userId}" must not go above the base URL.',
                ['userId' => 'SECRET']
            ],
            'an unknown name'          => [
                '/users/{userId}',
                'Path "/users/{userId}" and its parameters do not have the same names: userId, user\x0AId.',
                ["user\nId" => 'SECRET']
            ],
            'a placeholder of a query' => [
                '/users?id={userId}',
                'Path "/users" and its parameters do not have the same names: userId.',
                ['userId' => 'SECRET']
            ]
        ];
    }

    public static function baseUrlsThatAreNotHttps(): array
    {
        return [
            'http'                    => ['http://localhost:8080', 'http://localhost:8080'],
            'empty'                   => ['', ''],
            'http in capital letters' => ['HTTP://api.example.com', 'HTTP://api.example.com'],
            'http with secrets'       => ['http://user:SECRET@api.test/v1?key=SECRET', 'http://api.test/v1']
        ];
    }

    public static function requestsWithTheirHeaders(): array
    {
        $json = 'application/json';
        $form = 'application/x-www-form-urlencoded';
        $capture = Request::post(url: '/charges/1/capture');

        return [
            'a GET'                        => [Request::get(url: '/charges'), ['Accept' => $json]],
            'a DELETE'                     => [Request::delete(url: '/charges/1'), ['Accept' => $json]],
            'a POST without a body'        => [$capture, ['Accept' => $json]],
            'a POST with a body'           => [
                Request::post(url: '/charges', body: ['amount' => 1]),
                ['Accept' => $json, 'Content-Type' => $json]
            ],
            'an empty array'               => [
                Request::post(url: '/charges', body: []),
                ['Accept' => $json, 'Content-Type' => $json]
            ],
            'an empty object'              => [
                $capture->withObjectBody(fields: []),
                ['Accept' => $json, 'Content-Type' => $json]
            ],
            'an empty form'                => [
                $capture->withFormBody(fields: []),
                ['Content-Type' => $form, 'Accept' => $json]
            ],
            'a type given without a body'  => [
                $capture->withHeader(name: 'content-type', value: 'text/csv'),
                ['content-type' => 'text/csv', 'Accept' => $json]
            ],
            'a body with its type removed' => [
                Request::post(url: '/charges', body: ['amount' => 1])->withoutHeader(name: 'Content-Type'),
                ['Accept' => $json]
            ]
        ];
    }

    public static function requestsWithoutTheJsonType(): array
    {
        $charge = Request::post(url: '/charges')->withoutHeader(name: 'CONTENT-TYPE');
        $form = 'application/x-www-form-urlencoded';

        return [
            'removed'                          => [$charge, ['X-Trace' => 'abc', 'Accept' => 'application/json']],
            'removed with another'             => [
                $charge->withoutHeader(name: 'accept'),
                ['X-Trace' => 'abc']
            ],
            'removed, and the request changed' => [
                $charge->withUrl(url: '/refunds')->withQueryParameters(queryParameters: ['page' => 1]),
                ['X-Trace' => 'abc', 'Accept' => 'application/json']
            ],
            'removed, then set'                => [
                $charge->withHeader(name: 'Content-Type', value: 'text/csv'),
                ['Content-Type' => 'text/csv', 'X-Trace' => 'abc', 'Accept' => 'application/json']
            ],
            'removed, then given a form'       => [
                $charge->withFormBody(fields: ['amount' => 1]),
                ['Content-Type' => $form, 'X-Trace' => 'abc', 'Accept' => 'application/json']
            ]
        ];
    }
}
