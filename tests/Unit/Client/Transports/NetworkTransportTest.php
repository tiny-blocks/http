<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Transports;

use GuzzleHttp\Exception\ResponseTransferException;
use GuzzleHttp\Psr7\HttpFactory;
use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Test\TinyBlocks\Http\Unit\BrokenStream;
use Test\TinyBlocks\Http\Unit\CapturingClient;
use Test\TinyBlocks\Http\Unit\ChunkedStream;
use Test\TinyBlocks\Http\Unit\DrainedStream;
use Test\TinyBlocks\Http\Unit\PsrClientException;
use Test\TinyBlocks\Http\Unit\PsrNetworkException;
use Test\TinyBlocks\Http\Unit\PsrRequestException;
use Test\TinyBlocks\Http\Unit\RecordingSleeper;
use Test\TinyBlocks\Http\Unit\RepeatedLinesStream;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use Test\TinyBlocks\Http\Unit\ThrowingClient;
use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Client\RedirectPolicy;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Resilience\InterruptionDetectingClient;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\HttpRequestFailed;
use TinyBlocks\Http\Exceptions\HttpRequestInvalid;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\Method;

final class NetworkTransportTest extends TestCase
{
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    public function testSendWhenBufferedThenReadsTheBodyAtOnce(): void
    {
        /** @Given a stream carrying a body */
        $stream = new ChunkedStream(payload: '{"id":1}', chunkSize: 8);

        /** @And a client */
        $client = new ScriptedClient();

        /** @And it answers with that stream */
        $client->answers($this->factory->createResponse()->withBody($stream));

        /** @When a request is sent through a buffering transport */
        NetworkTransport::with(client: $client, factory: $this->factory)
            ->send(request: Request::get(url: 'https://api.example.com/dragons'));

        /** @Then the body was read before the response was returned */
        self::assertNotSame([], $stream->requestedLengths());
    }

    public function testSendWhenNoBodyGivenThenForwardsEmptyBody(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And a transport over it */
        $transport = NetworkTransport::with(client: $client, factory: $this->factory);

        /** @When sending a request without body */
        $transport->send(request: Request::get(url: 'https://api.example.com/dragons'));

        /** @Then the PSR-7 request body is empty */
        self::assertNotNull($client->captured);
        self::assertSame('', (string)$client->captured->getBody());
    }

    public function testSendWhenStreamingThenLeavesTheBodyUnread(): void
    {
        /** @Given a stream carrying a body */
        $stream = new ChunkedStream(payload: "id;name\n1;Hydra\n", chunkSize: 4);

        /** @And a client */
        $client = new ScriptedClient();

        /** @And it answers with that stream */
        $client->answers($this->factory->createResponse()->withBody($stream));

        /** @When a request is sent through a streaming transport */
        NetworkTransport::streaming(client: $client, factory: $this->factory)
            ->send(request: Request::get(url: 'https://files.example.com/records.csv'));

        /** @Then nothing was read from the body */
        self::assertSame([], $stream->readCalls());
    }

    public function testSendWhenStreamingALargeCsvThenReadsItPieceByPiece(): void
    {
        /** @Given a CSV body of 126 MB produced line by line */
        $body = new RepeatedLinesStream(line: "100001;Acme Supplies;active\n", count: 4500000);

        /** @And a client */
        $client = new ScriptedClient();

        /** @And it answers with that body */
        $client->answers($this->factory->createResponse()->withBody($body));

        /** @And a response received through a streaming transport */
        $response = NetworkTransport::streaming(client: $client, factory: $this->factory)
            ->send(request: Request::get(url: 'https://files.example.com/records.csv'));

        /** @When the body is read piece by piece */
        $drained = DrainedStream::from(stream: $response->stream(), chunkSize: 8192);

        /** @Then every byte was read, in chunks, since the stream refuses a whole read */
        self::assertSame(126000000, $drained->bytes());
    }

    public function testSendWhenCustomHeaderMergedThenForwardsToPsrRequest(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And a transport over it */
        $transport = NetworkTransport::with(client: $client, factory: $this->factory);

        /** @When sending a request with a custom header merged in */
        $transport->send(
            request: Request::get(url: 'https://api.example.com/dragons')
                ->withMergedHeaders(defaults: Headers::fromArray(entries: ['X-Correlation-ID' => 'abc-123']))
        );

        /** @Then the PSR-7 request carries the custom header */
        self::assertNotNull($client->captured);
        self::assertSame('abc-123', $client->captured->getHeaderLine('X-Correlation-ID'));
    }

    public function testSendWhenRedirectedAndRetriedThenResendsTheSameForm(): void
    {
        /** @Given a network failing once, then redirecting, then answering */
        $network = new ScriptedClient();

        /** @And the answers it gives */
        $network->answers(
            $this->factory->createResponse(503),
            $this->factory->createResponse(307)->withHeader('Location', '/v2/token'),
            $this->factory->createResponse(200)
        );

        /** @And a client following redirects and retrying every request over it */
        $client = RetryingClient::create()
            ->withClient(client: RedirectPolicy::upTo(maxHops: 1)->applyTo(client: $network, factory: $this->factory))
            ->withSleeper(sleeper: new RecordingSleeper())
            ->withNonIdempotentRequests()
            ->build();

        /** @When sending a request with a form */
        NetworkTransport::with(client: $client, factory: $this->factory)->send(
            request: Request::post(url: 'https://auth.example.com/v1/token')->withFormBody(fields: ['scope' => 'read'])
        );

        /** @Then every request carried the form and its Content-Type */
        self::assertSame(
            array_fill(0, 3, ['scope=read', 'application/x-www-form-urlencoded']),
            Collection::createFrom(elements: $network->requests())
                ->map(transformations: static fn(RequestInterface $request): array => [
                    (string)$request->getBody(),
                    $request->getHeaderLine('Content-Type')
                ])
                ->toArray()
        );
    }

    public function testSendWhenBodyGivenThenForwardsJsonAndContentTypeHeader(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 201);

        /** @And a transport over it */
        $transport = NetworkTransport::with(client: $client, factory: $this->factory);

        /** @When sending a request with a JSON body and a Content-Type default */
        $transport->send(
            request: Request::post(url: 'https://api.example.com/dragons', body: ['name' => 'Hydra'])
                ->withMergedHeaders(defaults: Headers::fromArray(entries: ['Content-Type' => 'application/json']))
        );

        /** @Then the PSR-7 request carries JSON and the Content-Type header */
        self::assertNotNull($client->captured);
        self::assertSame('{"name":"Hydra"}', (string)$client->captured->getBody());
        self::assertSame('application/json', $client->captured->getHeaderLine('Content-Type'));
    }

    public function testSendWhenFormContentTypeSetByHandThenStillForwardsJson(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http over it */
        $http = Http::with(
            baseUrl: 'https://auth.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory)
        );

        /** @When sending an array body with a form Content-Type set by hand */
        $http->send(
            request: Request::post(
                url: '/oauth/token',
                body: ['scope' => 'read'],
                headers: Headers::from(ContentType::applicationFormUrlencoded())
            )
        );

        /** @Then the PSR-7 request carries JSON */
        self::assertNotNull($client->captured);
        self::assertSame('{"scope":"read"}', (string)$client->captured->getBody());

        /** @And the header set by hand */
        self::assertSame(['application/x-www-form-urlencoded'], $client->captured->getHeader('Content-Type'));
    }

    public function testSendWhenFormGivenThenForwardsTheFormAndItsContentType(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And an Http over it whose default headers name another Content-Type */
        $http = Http::with(
            baseUrl: 'https://auth.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory),
            defaultHeaders: Headers::from(ContentType::applicationJson())
        );

        /** @When sending a request with a form */
        $http->send(
            request: Request::post(url: '/oauth/token')
                ->withFormBody(fields: ['grant_type' => 'client_credentials', 'scope' => 'read write'])
        );

        /** @Then the PSR-7 request carries the form */
        self::assertNotNull($client->captured);
        self::assertSame('grant_type=client_credentials&scope=read+write', (string)$client->captured->getBody());

        /** @And the Content-Type describing it, once */
        self::assertSame(['application/x-www-form-urlencoded'], $client->captured->getHeader('Content-Type'));

        /** @And JSON is still what it accepts */
        self::assertSame('application/json', $client->captured->getHeaderLine('Accept'));
    }

    public function testSendWhenStreamingWithCeilingThenAppliesItToTheContent(): void
    {
        /** @Given a client */
        $client = new ScriptedClient();

        /** @And it answers with a body above three bytes */
        $client->answers($this->factory->createResponse()->withBody($this->factory->createStream('id;name')));

        /** @And a response received through a streaming transport with a ceiling of three bytes */
        $response = NetworkTransport::streaming(client: $client, factory: $this->factory, maxBytes: 3)
            ->send(request: Request::get(url: 'https://files.example.com/records.csv'));

        /** @Then an exception describing the crossed ceiling is thrown */
        $this->expectException(ResponseBodyTooLarge::class);
        $this->expectExceptionMessage('Response body exceeds the maximum of 3 bytes.');

        /** @When reading the raw content */
        $response->content();
    }

    public function testSendWhenBodyHasInvalidUtf8ThenSubstitutesAndStillSends(): void
    {
        /** @Given a capturing client */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And a transport configured with it */
        $transport = NetworkTransport::with(client: $client, factory: $this->factory);

        /** @When sending a request whose body contains a non-UTF-8 byte sequence */
        $transport->send(
            request: Request::post(url: 'https://api.example.com/dragons', body: ['value' => "\xB0\xB1\xB2"])
        );

        /** @Then the PSR-7 request body carries the JSON-escaped replacement character */
        self::assertNotNull($client->captured);
        self::assertStringContainsString('\ufffd', (string)$client->captured->getBody());
    }

    public function testSendWhenResponseIsInterruptedThenThrowsHttpNetworkFailed(): void
    {
        /** @Given a network that breaks after the headers arrived */
        $network = new ScriptedClient();

        /** @And the failure it raises */
        $network->answers(
            new ResponseTransferException(
                'connection reset',
                $this->factory->createRequest('GET', 'https://api.example.com/dragons'),
                $this->factory->createResponse()
            )
        );

        /** @And a transport over a client detecting the interruption */
        $transport = NetworkTransport::with(
            client: InterruptionDetectingClient::from(client: $network),
            factory: $this->factory
        );

        /** @Then a network failure is raised */
        $this->expectException(HttpNetworkFailed::class);

        /** @When a request is sent */
        $transport->send(request: Request::get(url: 'https://api.example.com/dragons'));
    }

    public function testSendWhenSuccessfulPsrResponseGivenThenWrapsInClientResponse(): void
    {
        /** @Given a client that returns a 200 response */
        $client = CapturingClient::returningStatus(statusCode: 200);

        /** @And a transport over it */
        $transport = NetworkTransport::with(client: $client, factory: $this->factory);

        /** @When sending a request */
        $response = $transport->send(request: Request::get(url: 'https://api.example.com/dragons'));

        /** @Then the response code is correct */
        self::assertSame(Code::OK, $response->code());
    }

    public function testSendWhenTheFactoryRefusesTheUrlThenThrowsHttpRequestInvalid(): void
    {
        /** @Given an Http over a factory that refuses invalid UTF-8 in a URL */
        $http = Http::with(baseUrl: 'https://user:SECRET@api.example.com', transport: NetworkTransport::with(
            client: CapturingClient::returningStatus(statusCode: 200),
            factory: new HttpFactory()
        ));

        try {
            /** @When a request with such a URL is sent */
            $http->send(request: Request::get(url: "/caf\xE9", queryParameters: ['token' => 'SECRET']));
            self::fail('HttpRequestInvalid was expected.');
        } catch (HttpRequestInvalid $exception) {
            /** @Then the message names the request without its secrets */
            self::assertStringStartsWith(
                "Request is invalid for GET https://api.example.com/caf\xE9: ",
                $exception->getMessage()
            );
            self::assertStringNotContainsString('SECRET', $exception->getMessage());

            /** @And the reason is the one of the factory */
            self::assertStringStartsWith('Unable to parse URI', $exception->reason());

            /** @And the exception of the factory is kept */
            self::assertInstanceOf(InvalidArgumentException::class, $exception->getPrevious());
        }
    }

    public function testSendWhenTheConnectionFailsInTheBodyThenThrowsHttpNetworkFailed(): void
    {
        /** @Given a client */
        $client = new ScriptedClient();

        /** @And it answers with a body whose connection fails after its first bytes */
        $client->answers($this->factory->createResponse()->withBody(
            new BrokenStream(failure: new RuntimeException('connection reset'), payload: '{"id":1')
        ));

        try {
            /** @When a request is sent through a buffering transport */
            NetworkTransport::with(client: $client, factory: $this->factory)
                ->send(request: Request::post(url: 'https://api.example.com/dragons'));
            self::fail('HttpNetworkFailed was expected.');
        } catch (HttpNetworkFailed $failure) {
            /** @Then the failure names the request */
            self::assertSame('https://api.example.com/dragons', $failure->url());
            self::assertSame(Method::POST, $failure->method());

            /** @And the reason */
            self::assertSame('Response body could not be read to its end: connection reset', $failure->reason());

            /** @And the failure of the body is preserved */
            self::assertInstanceOf(ResponseBodyIsIncomplete::class, $failure->getPrevious());
        }
    }

    public function testSendWhenClientRaisesNetworkExceptionThenThrowsHttpNetworkFailed(): void
    {
        /** @Given a PSR-18 client that throws NetworkExceptionInterface */
        $transport = NetworkTransport::with(
            client: ThrowingClient::throwing(exception: new PsrNetworkException('connection refused')),
            factory: $this->factory
        );

        /** @Then HttpNetworkFailed is thrown */
        $this->expectException(HttpNetworkFailed::class);

        /** @When sending the request */
        $transport->send(request: Request::get(url: 'https://api.example.com/dragons'));
    }

    public function testSendWhenClientRaisesRequestExceptionThenThrowsHttpRequestInvalid(): void
    {
        /** @Given a PSR-18 client that throws RequestExceptionInterface */
        $transport = NetworkTransport::with(
            client: ThrowingClient::throwing(exception: new PsrRequestException('bad request')),
            factory: $this->factory
        );

        /** @Then HttpRequestInvalid is thrown */
        $this->expectException(HttpRequestInvalid::class);

        /** @When sending the request */
        $transport->send(request: Request::get(url: 'https://api.example.com/dragons'));
    }

    public function testSendWhenClientRaisesGenericClientExceptionThenThrowsHttpRequestFailed(): void
    {
        /** @Given a PSR-18 client that throws a generic ClientExceptionInterface */
        $transport = NetworkTransport::with(
            client: ThrowingClient::throwing(exception: new PsrClientException('generic failure')),
            factory: $this->factory
        );

        /** @Then HttpRequestFailed is thrown */
        $this->expectException(HttpRequestFailed::class);

        /** @When sending the request */
        $transport->send(request: Request::get(url: 'https://api.example.com/dragons'));
    }

    public function testSendWhenClientRaisesRequestExceptionThenExceptionMessageDescribesInvalidRequest(): void
    {
        /** @Given a transport whose client throws RequestExceptionInterface */
        $transport = NetworkTransport::with(
            client: ThrowingClient::throwing(exception: new PsrRequestException('bad request')),
            factory: $this->factory
        );

        try {
            /** @When sending the request */
            $transport->send(request: Request::post(url: 'https://api.example.com/dragons'));
            self::fail('HttpRequestInvalid was expected.');
        } catch (HttpRequestInvalid $exception) {
            /** @Then the message names the method, the URL, and the client-supplied reason */
            self::assertStringContainsString('POST', $exception->getMessage());
            self::assertStringContainsString('https://api.example.com/dragons', $exception->getMessage());
            self::assertStringContainsString('bad request', $exception->getMessage());
        }
    }

    public function testSendWhenClientRaisesGenericClientExceptionThenExceptionMessageDescribesClientFailure(): void
    {
        /** @Given a transport whose client throws a generic ClientExceptionInterface */
        $transport = NetworkTransport::with(
            client: ThrowingClient::throwing(exception: new PsrClientException('generic failure')),
            factory: $this->factory
        );

        try {
            /** @When sending the request */
            $transport->send(request: Request::delete(url: 'https://api.example.com/dragons'));
            self::fail('HttpRequestFailed was expected.');
        } catch (HttpRequestFailed $exception) {
            /** @Then the message names the method, the URL, and the client-supplied reason */
            self::assertStringContainsString('DELETE', $exception->getMessage());
            self::assertStringContainsString('https://api.example.com/dragons', $exception->getMessage());
            self::assertStringContainsString('generic failure', $exception->getMessage());
        }
    }
}
