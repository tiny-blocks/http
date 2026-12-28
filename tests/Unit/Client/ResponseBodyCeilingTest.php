<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Test\TinyBlocks\Http\Unit\ChunkedStream;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;

final class ResponseBodyCeilingTest extends TestCase
{
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    public function testFromWhenBodyAtCeilingGivenThenDecodesPayload(): void
    {
        /** @Given a JSON payload */
        $payload = '{"id":1}';

        /** @And a response carrying that payload */
        $psrResponse = $this->factory->createResponse(200)->withBody($this->factory->createStream($payload));

        /** @When wrapping the response with a ceiling equal to the payload size */
        $response = Response::from(response: $psrResponse, maxBytes: strlen($payload));

        /** @Then the payload is decoded */
        self::assertSame(['id' => 1], $response->body()->toArray());
    }

    public function testFromWhenLargeBodyGivenThenReadsItInBoundedPieces(): void
    {
        /** @Given a stream that yields as many bytes as asked, over a body of 200000 bytes */
        $stream = new ChunkedStream(payload: str_repeat('a', 200000), chunkSize: 300000);

        /** @When wrapping a response carrying that stream with the default ceiling */
        Response::from(response: $this->factory->createResponse()->withBody($stream));

        /** @Then no read asks for more than 64 KiB at a time */
        self::assertSame([65536, 65536, 65536, 65536, 65536], $stream->requestedLengths());
    }

    public function testFromWhenChunkedStreamGivenThenAssemblesFullPayload(): void
    {
        /** @Given a payload */
        $payload = '{"id":1,"name":"dragon"}';

        /** @And a stream that yields it three bytes at a time */
        $stream = new ChunkedStream(payload: $payload, chunkSize: 3);

        /** @And a response carrying that stream */
        $psrResponse = $this->factory->createResponse(200)->withBody($stream);

        /** @When wrapping the response with a ceiling above the payload size */
        $response = Response::from(response: $psrResponse, maxBytes: 1024);

        /** @Then every chunk is assembled before decoding */
        self::assertSame(['id' => 1, 'name' => 'dragon'], $response->body()->toArray());
    }

    public function testFromWhenCeilingIsNegativeAndBodyIsEmptyThenAcceptsIt(): void
    {
        /** @Given a response without a body */
        $psrResponse = $this->factory->createResponse(204);

        /** @When wrapping it with a ceiling below zero */
        $response = Response::from(response: $psrResponse, maxBytes: -1);

        /** @Then the empty body is accepted */
        self::assertSame('', $response->content());
    }

    public function testFromWhenCeilingIsTheLargestIntegerThenReadsTheWholeBody(): void
    {
        /** @Given a response with a body */
        $psrResponse = $this->factory->createResponse()->withBody($this->factory->createStream('{"id":1}'));

        /** @When wrapping it with no practical ceiling */
        $response = Response::from(response: $psrResponse, maxBytes: PHP_INT_MAX);

        /** @Then the whole body is read */
        self::assertSame('{"id":1}', $response->content());
    }

    public function testFromWhenChunkedStreamGivenThenNeverRequestsBeyondCeiling(): void
    {
        /** @Given a twenty byte payload */
        $payload = '{"name":"dragonfly"}';

        /** @And a stream that yields it seven bytes at a time */
        $stream = new ChunkedStream(payload: $payload, chunkSize: 7);

        /** @And a response carrying that stream */
        $psrResponse = $this->factory->createResponse(200)->withBody($stream);

        /** @When wrapping the response with a ceiling of one hundred bytes */
        $response = Response::from(response: $psrResponse, maxBytes: 100);

        /** @Then the payload is decoded */
        self::assertSame(['name' => 'dragonfly'], $response->body()->toArray());

        /** @And every read requests the remaining allowance, never more */
        self::assertSame([101, 94, 87, 81], $stream->requestedLengths());
    }

    public function testFromWhenBodyExceedsCeilingGivenThenThrowsResponseBodyTooLarge(): void
    {
        /** @Given a JSON payload */
        $payload = '{"id":1}';

        /** @And a response carrying that payload */
        $psrResponse = $this->factory->createResponse(200)->withBody($this->factory->createStream($payload));

        /** @Then an exception describing the crossed ceiling is thrown */
        $this->expectException(ResponseBodyTooLarge::class);
        $this->expectExceptionMessage('Response body exceeds the maximum of 7 bytes.');

        /** @When wrapping the response with a ceiling below the payload size */
        Response::from(response: $psrResponse, maxBytes: (strlen($payload) - 1));
    }

    public function testFromWhenBodyExceedsCeilingGivenThenTheFailureCarriesTheCeiling(): void
    {
        /** @Given a response whose body is larger than three bytes */
        $psrResponse = $this->factory->createResponse()->withBody($this->factory->createStream('{"id":1}'));

        try {
            /** @When wrapping it with a ceiling of three bytes */
            Response::from(response: $psrResponse, maxBytes: 3);
            self::fail('ResponseBodyTooLarge was expected.');
        } catch (ResponseBodyTooLarge $failure) {
            /** @Then the failure exposes the ceiling that was crossed */
            self::assertSame(3, $failure->maxBytes());
        }
    }

    public function testFromResponseWhenBodyExceedsCeilingThenLeavesTheCallerStreamOpen(): void
    {
        /** @Given a caller stream */
        $stream = $this->createMock(StreamInterface::class);

        /** @And it is longer than a three byte ceiling */
        $stream->method('read')->willReturn('abcd');

        /** @Then the caller stream is never closed */
        $stream->expects(self::never())->method('close');

        /** @And the ceiling is reported */
        $this->expectException(ResponseBodyTooLarge::class);

        /** @When decoding a body from a response carrying that stream */
        Body::fromResponse(response: $this->factory->createResponse()->withBody($stream), maxBytes: 3);
    }

    public function testFromWhenCeilingIsNegativeAndBodyIsNotEmptyThenThrowsResponseBodyTooLarge(): void
    {
        /** @Given a response with a body */
        $psrResponse = $this->factory->createResponse()->withBody($this->factory->createStream('a'));

        /** @Then the ceiling is reported as zero */
        $this->expectException(ResponseBodyTooLarge::class);
        $this->expectExceptionMessage('Response body exceeds the maximum of 0 bytes.');

        /** @When wrapping it with a ceiling below zero */
        Response::from(response: $psrResponse, maxBytes: -1);
    }
}
