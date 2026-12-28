<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\MalformedPath;
use TinyBlocks\Http\Exceptions\MethodIsUnknown;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedNode;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\HttpBuilder;
use TinyBlocks\Http\Link;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\Http\Server\Request as ServerRequestReader;
use TinyBlocks\Http\Server\Response;
use TinyBlocks\Http\UserAgent;

final class RefusedTextTest extends TestCase
{
    protected function setUp(): void
    {
        ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDown(): void
    {
        ini_restore('zend.exception_ignore_args');
    }

    #[DataProvider('refusedSecrets')]
    public function testRefusalWhenTheTextIsASecretThenTheStackTraceHidesIt(Closure $refusal): void
    {
        /** @Given a call that gives the text SECRET in a value the library refuses */
        $texts = [];

        try {
            /** @When the call is made */
            $refusal();
            self::fail('HttpException was expected.');
        } catch (HttpException $exception) {
            /** @Then no argument of the stack trace has the secret */
            $arguments = array_column($exception->getTrace(), 'args');
            array_walk_recursive($arguments, static function (mixed $argument) use (&$texts): void {
                $texts[] = $argument;
            });

            self::assertNotEmpty($texts);
            self::assertStringNotContainsString('SECRET', implode(' ', array_filter($texts, is_string(...))));
        }
    }

    public function testMethodWhenItHasControlCharactersThenTheMessageEscapesThem(): void
    {
        /** @Given a server request from an implementation that accepts any method */
        $request = $this->createStub(ServerRequestInterface::class);

        /** @And its method has a line break */
        $request->method('getMethod')->willReturn("GET\n");

        /** @Then the message shows the line break as an escape */
        $this->expectException(MethodIsUnknown::class);
        $this->expectExceptionMessage('Method <GET\x0A> has no named Method case.');

        /** @When the method is read */
        ServerRequestReader::from(request: $request)->method();
    }

    #[DataProvider('namesWithSpecialCharacters')]
    public function testCreateWhenACookieNameIsRefusedThenTheMessageKeepsReadableText(
        string $name,
        string $expected
    ): void {
        /** @Given a name with characters beyond ASCII */

        /** @Then only the ones that change how a line is shown are escaped */
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage($expected);

        /** @When a cookie is created with it */
        Cookie::create(name: $name, value: 'abc');
    }

    #[DataProvider('refusedTextsWithControlCharacters')]
    public function testRefusalWhenTheTextHasControlCharactersThenTheMessageEscapesThem(
        Closure $refusal,
        string $expected
    ): void {
        /** @Given a call that gives a text with control characters */

        /** @Then the message shows each one as an escape */
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage($expected);

        /** @When the call is made */
        $refusal();
    }

    public function testSendWhenTheClientFailsWithControlCharactersThenTheReasonEscapesThem(): void
    {
        /** @Given a client that fails with the text of a remote server */
        $client = ThrowingClient::throwing(exception: new PsrNetworkException(message: "220 ready\r\n\x1B[31mfake"));

        /** @And a transport over it */
        $transport = NetworkTransport::with(client: $client, factory: new Psr17Factory());

        try {
            /** @When a request is sent */
            Http::with(baseUrl: 'https://api.example.com', transport: $transport)
                ->send(request: Request::get(url: '/dragons'));
            self::fail('HttpNetworkFailed was expected.');
        } catch (HttpNetworkFailed $exception) {
            /** @Then the reason is one line of plain text */
            self::assertSame('220 ready\x0D\x0A\x1B[31mfake', $exception->reason());
        }
    }

    public function testSendWhenThePathHasControlCharactersThenTheExceptionKeepsTheOriginalPath(): void
    {
        /** @Given a path with a line break */
        $path = "/dragons\n1";

        try {
            /** @When a request to it is sent */
            Http::with(baseUrl: 'https://api.example.com', transport: InMemoryTransport::with(responses: []))
                ->send(request: Request::get(url: $path));
            self::fail('MalformedPath was expected.');
        } catch (MalformedPath $exception) {
            /** @Then the path is readable as it was given */
            self::assertSame($path, $exception->path());
        }
    }

    public static function refusedSecrets(): array
    {
        $transport = InMemoryTransport::with(responses: []);
        $response = Response::noContent();
        $element = ForwardedElement::of(for: ForwardedNode::of(address: '203.0.113.9'));

        return [
            'a cookie'                      => [static fn() => Cookie::create(name: 'sid', value: 'SECRET;')],
            'a cookie with a bad name'      => [static fn() => Cookie::create(name: 's d', value: 'SECRET')],
            'a replaced cookie value'       => [
                static fn() => Cookie::create(name: 'sid', value: '')->withValue(value: "SECRET\n")
            ],
            'an array of headers'           => [static fn() => Headers::fromArray(entries: ['A' => "SECRET\n"])],
            'a header of headers'           => [static fn() => Headers::empty()->with(name: 'A', value: "SECRET\n")],
            'a header object'               => [
                static fn() => Headers::from(new RawHeader(name: 'A', value: "SECRET\n"))
            ],
            'a header of a request'         => [
                static fn() => Request::get(url: '/')->withHeader(name: 'A', value: "SECRET\n")
            ],
            'a header of a response'        => [static fn() => $response->withHeader('A', "SECRET\n")],
            'a header list of a response'   => [static fn() => $response->withHeader('A', ['SECRET', "\n"])],
            'a header without a text'       => [static fn() => $response->withHeader('A', [['SECRET']])],
            'an added header of a response' => [static fn() => $response->withAddedHeader('A', "SECRET\n")],
            'a base URL'                    => [
                static fn() => Http::with(baseUrl: 'ftp://user:SECRET@example.com', transport: $transport)
            ],
            'a base URL of the builder'     => [
                static fn() => Http::create()->withBaseUrl(url: 'ftp://user:SECRET@example.com')
            ],
            'a base URL of the constructor' => [
                static fn() => new HttpBuilder(
                    baseUrl: 'ftp://user:SECRET@example.com',
                    transport: $transport,
                    defaultHeaders: null
                )->build()
            ],
            'a path with a scheme'          => [
                static fn() => Http::with(baseUrl: 'https://user:SECRET@example.com', transport: $transport)
                    ->send(request: Request::get(url: '//example.com?token=SECRET'))
            ],
            'a path with a line break'      => [
                static fn() => Http::with(baseUrl: 'https://user:SECRET@example.com', transport: $transport)
                    ->send(request: Request::get(url: "/dragons?token=SECRET\n"))
            ],
            'a URL that cannot be reached'  => [
                static fn() => Http::with(
                    baseUrl: 'https://user:SECRET@example.com',
                    transport: NetworkTransport::with(
                        client: ThrowingClient::throwing(
                            exception: new PsrNetworkException(message: 'No route to https://user:SECRET@example.com')
                        ),
                        factory: new Psr17Factory()
                    )
                )->send(request: Request::get(url: '/dragons'))
            ],
            'a link'                        => [
                static fn() => Link::to(uri: 'https://example.com?token=SECRET<', relation: LinkRelation::NEXT)
            ],
            'a user agent'                  => [static fn() => UserAgent::from(product: "SECRET\n")],
            'a user agent version'          => [
                static fn() => UserAgent::from(product: 'MyApp', version: "SECRET\n")
            ],
            'a forwarded element'           => [static fn() => ForwardedElement::from(value: 'for=SECRET')],
            'a forwarded host'              => [static fn() => $element->withHost(host: 'SECRET /')],
            'a forwarded proto'             => [static fn() => $element->withProto(proto: 'SECRET /')],
            'a forwarded node'              => [static fn() => ForwardedNode::from(value: 'SECRET')],
            'a forwarded address'           => [static fn() => ForwardedNode::of(address: 'SECRET')]
        ];
    }

    public static function namesWithSpecialCharacters(): array
    {
        return [
            'accents'                   => ['não há', 'Cookie name <não há> is invalid.'],
            'text that is not UTF-8'    => ["caf\xE9 \x1B", "Cookie name <caf\xE9 \\x1B> is invalid."],
            'a C1 control character'    => ["a \u{9B}31m", 'Cookie name <a \u{009B}31m> is invalid.'],
            'a line separator'          => ["a \u{2028}b", 'Cookie name <a \u{2028}b> is invalid.'],
            'a mark that reverses text' => ["a \u{202E}b", 'Cookie name <a \u{202E}b> is invalid.'],
            'a mark that isolates text' => ["a \u{2067}b", 'Cookie name <a \u{2067}b> is invalid.']
        ];
    }

    public static function refusedTextsWithControlCharacters(): array
    {
        return [
            'a cookie name'      => [
                static fn() => Cookie::create(name: "sid\r\n", value: 'abc'),
                'Cookie name <sid\x0D\x0A> is invalid.'
            ],
            'a cookie path'      => [
                static fn() => Cookie::create(name: 'sid', value: 'abc')->withPath(path: "/\x00"),
                'Cookie path </\x00> is invalid.'
            ],
            'a cookie domain'    => [
                static fn() => Cookie::create(name: 'sid', value: 'abc')->withDomain(domain: "a\x7F"),
                'Cookie domain <a\x7F> is invalid.'
            ],
            'a header name'      => [
                static fn() => Headers::fromArray(entries: ["X\n" => 'abc']),
                'Header name <X\x0A> is invalid.'
            ],
            'a protocol version' => [
                static fn() => Response::noContent()->withProtocolVersion("1.1\n"),
                'Protocol version <1.1\x0A> is not supported.'
            ],
            'a link'             => [
                static fn() => Link::to(uri: "/items\n", relation: LinkRelation::NEXT),
                'Link URI </items\x0A> is invalid.'
            ],
            'a base URL'         => [
                static fn() => Http::create()->withBaseUrl(url: "https://example.com\t"),
                'Base URL <https://example.com\x09> is invalid.'
            ],
            'a path'             => [
                static fn() => Http::with(
                    baseUrl: 'https://example.com',
                    transport: InMemoryTransport::with(responses: [])
                )->send(request: Request::get(url: "/items\n2026-01-01 admin logged in")),
                'Path "/items\x0A2026-01-01 admin logged in" is malformed'
            ]
        ];
    }
}
