<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Transports;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\Http\Unit\CapturingClient;
use Test\TinyBlocks\Http\Unit\ChunkedStream;
use Test\TinyBlocks\Http\Unit\DrainedStream;
use Test\TinyBlocks\Http\Unit\PsrClientException;
use Test\TinyBlocks\Http\Unit\PsrNetworkException;
use Test\TinyBlocks\Http\Unit\PsrRequestException;
use Test\TinyBlocks\Http\Unit\RepeatedLinesStream;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use Test\TinyBlocks\Http\Unit\ThrowingClient;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\HttpRequestFailed;
use TinyBlocks\Http\Exceptions\HttpRequestInvalid;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Headers;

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
