<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\BaseUrlSchemes;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\BaseUrlIsInvalid;
use TinyBlocks\Http\Exceptions\BaseUrlIsNotHttps;
use TinyBlocks\Http\Exceptions\HttpConfigurationInvalid;
use TinyBlocks\Http\Exceptions\MalformedPath;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\HttpBuilder;

final class HttpBuilderTest extends TestCase
{
    public function testWithBaseUrlWhenHttpGivenThenAccepts(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @When setting a valid http:// base URL */
        $updated = $builder->withBaseUrl(url: 'http://localhost:8080');

        /** @Then a new builder instance is returned without throwing */
        self::assertNotSame($builder, $updated);
    }

    public function testWithBaseUrlWhenHttpsGivenThenAccepts(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @When setting a valid https:// base URL */
        $updated = $builder->withBaseUrl(url: 'https://api.example.com');

        /** @Then a new builder instance is returned without throwing */
        self::assertNotSame($builder, $updated);
    }

    public function testCreateWhenInvokedThenReturnsEmptyBuilder(): void
    {
        /** @When calling Http::create() */
        $builder = Http::create();

        /** @Then a builder instance is returned */
        self::assertInstanceOf(HttpBuilder::class, $builder);
    }

    public function testWithBaseUrlWhenEmptyStringGivenThenAccepts(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @When setting an empty base URL */
        $updated = $builder->withBaseUrl(url: '');

        /** @Then a new builder instance is returned without throwing */
        self::assertNotSame($builder, $updated);
    }

    public function testWithBaseUrlWhenInvokedThenReturnsNewBuilder(): void
    {
        /** @Given an empty builder */
        $original = Http::create();

        /** @When calling withBaseUrl */
        $updated = $original->withBaseUrl(url: 'https://api.example.com');

        /** @Then a new builder instance is returned */
        self::assertNotSame($original, $updated);
    }

    #[DataProvider('baseUrlsThatAreNotHttps')]
    public function testBuildWhenSchemesNotGivenThenAcceptsAnyBaseUrl(string $url, string $expected): void
    {
        /** @Given a transport */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And a builder that does not name the accepted schemes */
        $builder = Http::create()->withBaseUrl(url: $url)->withTransport(transport: $transport);

        /** @When the client is built and sends a request */
        $builder->build()->send(request: Request::get(url: '/v1/items'));

        /** @Then the request leaves under the base URL */
        self::assertSame($expected, $transport->lastReceivedRequest()?->url());
    }

    public function testWithBaseUrlWhenUppercaseHttpsGivenThenAccepts(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @When setting a base URL with uppercase scheme */
        $updated = $builder->withBaseUrl(url: 'HTTPS://api.example.com');

        /** @Then a new builder instance is returned without throwing */
        self::assertNotSame($builder, $updated);
    }

    public function testWithTransportWhenInvokedThenReturnsNewBuilder(): void
    {
        /** @Given an empty builder */
        $original = Http::create();

        /** @And a fresh transport */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: new Psr17Factory()
        );

        /** @When calling withTransport */
        $updated = $original->withTransport(transport: $transport);

        /** @Then a new builder instance is returned */
        self::assertNotSame($original, $updated);
    }

    public function testWithWhenInvokedDirectlyThenReturnsWorkingHttp(): void
    {
        /** @Given a transport seeded with one response */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @When constructing Http directly via Http::with */
        $http = Http::with(baseUrl: 'https://api.example.com', transport: $transport);

        /** @And a simple GET request */
        $request = Request::get(url: '/dragons');

        /** @Then the instance can send requests and returns the correct response */
        self::assertSame(Code::OK, $http->send(request: $request)->code());
    }

    public function testBuildWhenFullyConfiguredThenProducesWorkingHttp(): void
    {
        /** @Given a transport seeded with one response */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And a fully configured builder */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: $transport)
            ->build();

        /** @When sending a request */
        $response = $http->send(request: Request::get(url: '/dragons'));

        /** @Then the response is returned correctly */
        self::assertSame(Code::OK, $response->code());
    }

    #[DataProvider('baseUrlsThatAreNotHttps')]
    public function testBuildWhenHttpAcceptedAgainThenAcceptsAnyBaseUrl(string $url, string $expected): void
    {
        /** @Given a transport */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And a builder accepting https only */
        $builder = Http::create()
            ->withBaseUrl(url: $url)
            ->withTransport(transport: $transport)
            ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY);

        /** @When http is accepted again, and a request is sent */
        $builder
            ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTP_AND_HTTPS)
            ->build()
            ->send(request: Request::get(url: '/v1/items'));

        /** @Then the request leaves under the base URL */
        self::assertSame($expected, $transport->lastReceivedRequest()?->url());
    }

    #[DataProvider('refusedBuilders')]
    public function testBuildWhenOnlyHttpsAcceptedThenBaseUrlIsNotHttps(HttpBuilder $builder, string $expected): void
    {
        /** @Given a builder accepting https only, with a base URL that is not https */
        /** @Then an exception naming the base URL without its secrets is raised */
        $template = 'Base URL <%s> is not https. An http:// or empty base URL is refused when only https is accepted.';
        $this->expectException(BaseUrlIsNotHttps::class);
        $this->expectExceptionMessage(sprintf($template, $expected));

        /** @When the client is built */
        $builder->build();
    }

    public function testBuildWhenDefaultHeadersProvidedThenReachTransport(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And a builder configured with a default header */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: NetworkTransport::with(client: $client, factory: new Psr17Factory()))
            ->withDefaultHeaders(headers: Headers::fromArray(entries: ['Authorization' => 'Bearer token']))
            ->build();

        /** @When sending a request */
        $http->send(request: Request::get(url: '/dragons'));

        /** @Then the default header reaches the transport */
        self::assertNotNull($client->captured);
        self::assertSame('Bearer token', $client->captured->getHeaderLine('Authorization'));
    }

    public function testWithDefaultHeadersWhenInvokedThenReturnsNewBuilder(): void
    {
        /** @Given an empty builder */
        $original = Http::create();

        /** @When calling withDefaultHeaders */
        $updated = $original->withDefaultHeaders(
            headers: Headers::fromArray(entries: ['Authorization' => 'Bearer token'])
        );

        /** @Then a new builder instance is returned */
        self::assertNotSame($original, $updated);
    }

    public function testBuildWhenOnlyHttpsAcceptedThenAcceptsAnHttpsBaseUrl(): void
    {
        /** @Given a transport */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And a builder accepting https only, with the scheme in another case */
        $builder = Http::create()
            ->withBaseUrl(url: 'HTTPS://api.example.com')
            ->withTransport(transport: $transport)
            ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY);

        /** @When the client is built and sends a request */
        $builder->build()->send(request: Request::get(url: '/v1/items'));

        /** @Then the request leaves under the base URL */
        self::assertSame('HTTPS://api.example.com/v1/items', $transport->lastReceivedRequest()?->url());
    }

    #[DataProvider('refusedUrlsWithSecrets')]
    public function testWithBaseUrlWhenRefusedThenTheMessageCarriesNoSecret(string $url, string $expected): void
    {
        /** @Given a base URL that is refused and carries a secret */
        /** @Then the exception names it without the secret */
        $template = 'Base URL <%s> is invalid.';
        $this->expectException(BaseUrlIsInvalid::class);
        $this->expectExceptionMessage(sprintf($template, $expected));

        /** @When it is given to the builder */
        Http::create()->withBaseUrl(url: $url);
    }

    public function testWithBaseUrlWhenInvokedThenOriginalBuilderStillThrows(): void
    {
        /** @Given an empty builder */
        $original = Http::create();

        /** @And the original builder receives a new base URL */
        $original->withBaseUrl(url: 'https://api.example.com');

        /** @Then the original builder still throws on build */
        $this->expectException(HttpConfigurationInvalid::class);

        /** @When calling build on the original builder */
        $original->build();
    }

    #[DataProvider('urlsOutsideTheBaseUrl')]
    public function testSendWhenOnlyHttpsAcceptedThenNoUrlGoesAroundTheBaseUrl(string $url): void
    {
        /** @Given an Http accepting only an HTTPS base URL */
        $http = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: InMemoryTransport::with(responses: []))
            ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY)
            ->build();

        /** @Then the request is refused before it reaches the transport */
        $this->expectException(MalformedPath::class);

        /** @When a request whose URL names a scheme or a host is sent */
        $http->send(request: Request::get(url: $url));
    }

    public function testWithTransportWhenInvokedThenOriginalBuilderStillThrows(): void
    {
        /** @Given an empty builder */
        $original = Http::create();

        /** @And a fresh transport */
        $transport = NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: new Psr17Factory()
        );

        /** @And a copy derived by adding the transport to the original */
        $configured = $original->withTransport(transport: $transport);

        /** @Then the derived copy is a separate instance from the original */
        self::assertNotSame($original, $configured);

        /** @And the original builder still throws on build */
        $this->expectException(HttpConfigurationInvalid::class);

        /** @When calling build on the original builder */
        $original->build();
    }

    public function testWithBaseUrlWhenFtpSchemeGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When setting an FTP base URL */
        $builder->withBaseUrl(url: 'ftp://example.com');
    }

    public function testBuildWhenBaseUrlMissingThenThrowsHttpConfigurationInvalid(): void
    {
        /** @Given a builder with no base URL */
        $builder = Http::create()->withTransport(
            transport: InMemoryTransport::with(responses: [])
        );

        /** @Then HttpConfigurationInvalid is thrown */
        $this->expectException(HttpConfigurationInvalid::class);
        $this->expectExceptionMessage('Base URL is required to build Http.');

        /** @When calling build */
        $builder->build();
    }

    public function testWithBaseUrlWhenControlCharGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When setting a base URL containing a control character */
        $builder->withBaseUrl(url: "https://api.example.com\x00");
    }

    public function testBuildWhenTransportMissingThenThrowsHttpConfigurationInvalid(): void
    {
        /** @Given a builder with no transport */
        $builder = Http::create()->withBaseUrl(url: 'https://api.example.com');

        /** @Then HttpConfigurationInvalid is thrown */
        $this->expectException(HttpConfigurationInvalid::class);
        $this->expectExceptionMessage('Transport is required to build Http.');

        /** @When calling build */
        $builder->build();
    }

    public function testWithBaseUrlWhenJavascriptSchemeGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);
        $this->expectExceptionMessage('Base URL <javascript:alert(1)> is invalid');

        /** @When setting a javascript: scheme base URL */
        $builder->withBaseUrl(url: 'javascript:alert(1)');
    }

    public function testWithBaseUrlWhenProtocolRelativeGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When setting a protocol-relative base URL */
        $builder->withBaseUrl(url: '//host');
    }

    public function testBuildWhenBuilderConstructedWithAnFtpBaseUrlThenBaseUrlIsInvalid(): void
    {
        /** @Given a builder constructed with a base URL no builder method accepts */
        $builder = new HttpBuilder(
            baseUrl: 'ftp://api.example.com',
            transport: InMemoryTransport::with(responses: []),
            defaultHeaders: null
        );

        /** @Then an exception describing the invalid base URL is raised */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When the client is built */
        $builder->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY)->build();
    }

    public function testWithBaseUrlSchemesWhenInvokedThenKeepsTheRestOfTheConfiguration(): void
    {
        /** @Given a transport */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And a fully configured builder */
        $builder = Http::create()
            ->withBaseUrl(url: 'https://api.example.com')
            ->withTransport(transport: $transport)
            ->withDefaultHeaders(headers: Headers::fromArray(entries: ['X-Trace-Id' => 'abc-123']));

        /** @When the accepted schemes are given, and a request is sent */
        $builder
            ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY)
            ->build()
            ->send(request: Request::get(url: '/v1/items'));

        /** @Then the request carries the configuration of the builder */
        self::assertSame('abc-123', $transport->lastReceivedRequest()?->headers()->get(name: 'X-Trace-Id'));
    }

    public function testWithBaseUrlWhenSchemeEmbeddedInPathGivenThenThrowsBaseUrlIsInvalid(): void
    {
        /** @Given an empty builder */
        $builder = Http::create();

        /** @Then an exception indicating the base URL is invalid is thrown */
        $this->expectException(BaseUrlIsInvalid::class);

        /** @When setting a base URL with the scheme embedded mid-string */
        $builder->withBaseUrl(url: 'example.com?redirect=https://api.example.com');
    }

    public static function refusedBuilders(): array
    {
        $transport = InMemoryTransport::with(responses: []);
        $restricted = Http::create()->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY);

        return [
            'http, schemes given first' => [
                'builder'  => $restricted
                    ->withBaseUrl(url: 'http://api.example.com')
                    ->withTransport(transport: $transport)
                    ->withDefaultHeaders(headers: Headers::empty()),
                'expected' => 'http://api.example.com'
            ],
            'http, schemes given last'  => [
                'builder'  => Http::create()
                    ->withBaseUrl(url: 'http://api.example.com')
                    ->withTransport(transport: $transport)
                    ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY),
                'expected' => 'http://api.example.com'
            ],
            'http in capital letters'   => [
                'builder'  => Http::create()
                    ->withBaseUrl(url: 'HTTP://api.example.com')
                    ->withTransport(transport: $transport)
                    ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY),
                'expected' => 'HTTP://api.example.com'
            ],
            'http with secrets'         => [
                'builder'  => Http::create()
                    ->withBaseUrl(url: 'http://user:SECRET@api.example.com:8080/v1?api_key=SECRET')
                    ->withTransport(transport: $transport)
                    ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY),
                'expected' => 'http://api.example.com:8080/v1'
            ],
            'an empty base URL'         => [
                'builder'  => Http::create()
                    ->withBaseUrl(url: '')
                    ->withTransport(transport: $transport)
                    ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY),
                'expected' => ''
            ]
        ];
    }

    public static function urlsOutsideTheBaseUrl(): array
    {
        return [
            'http'              => ['http://api.example.com/v1/items'],
            'https'             => ['https://files.example.com/v1/items'],
            'capitalized http'  => ['HTTP://api.example.com/v1/items'],
            'protocol relative' => ['//files.example.com/v1/items'],
            'backslashes'       => ['\\\\files.example.com/v1/items']
        ];
    }

    public static function refusedUrlsWithSecrets(): array
    {
        return [
            'a query'                          => ['htps://api.test/v1?api_key=SECRET', 'htps://api.test/v1'],
            'user info'                        => ['htps://user:SECRET@api.test:8443/v1', 'htps://api.test:8443/v1'],
            'a fragment'                       => ['htps://api.test/v1#SECRET', 'htps://api.test/v1'],
            'a query on two lines'             => ["htps://api.test/v1?api_key=\nSECRET\n", 'htps://api.test/v1'],
            'user info without a host'         => ['htps://user:SECRET', 'htps://user'],
            'user info after one slash'        => ['htps:/user:SECRET@api.test/v1', 'htps:/api.test/v1'],
            'user info without a scheme'       => ['user:SECRET@api.test/v1', 'api.test/v1'],
            'user info read as a port'         => ['htps://user:12SECRET/v1', 'htps://user/v1'],
            'user info after backslashes'      => ['htps:\\\\user:SECRET@api.test/v1', 'htps:\\\\api.test/v1'],
            'user info with a slash'           => ['htps://user:SEC/RET@api.test/v1', 'htps://api.test/v1'],
            'user info with a line and slash'  => ["htps://user:SEC\n/RET@api.test/v1", 'htps://api.test/v1'],
            'user info with an at sign'        => ['htps://user:SEC@RET@api.test/v1', 'htps://api.test/v1'],
            'user info after a relative URL'   => ['//user:SECRET@api.test/v1', '//api.test/v1'],
            'nothing, with an address'         => ['htps://[2001:db8::17]:8443/v1', 'htps://[2001:db8::17]:8443/v1'],
            'nothing, with a port'             => ['htps://api.test:8443', 'htps://api.test:8443'],
            'nothing, with an at sign'         => ['/users/@me', '/users/@me'],
            'nothing, with a port and an at'   => ['htps://api.test:80/a:b/@me', 'htps://api.test:80/a:b/@me']
        ];
    }

    public static function baseUrlsThatAreNotHttps(): array
    {
        return [
            'http'  => ['http://localhost:8080', 'http://localhost:8080/v1/items'],
            'empty' => ['', '/v1/items']
        ];
    }
}
