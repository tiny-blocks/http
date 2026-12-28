<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Test\TinyBlocks\Http\Models\Fee;
use Test\TinyBlocks\Http\Unit\BrokenStream;
use Test\TinyBlocks\Http\Unit\ChunkedStream;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\HttpResponseUnsuccessful;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotJson;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Exceptions\ResponseStreamIsClosed;
use TinyBlocks\Http\Exceptions\ResponseStreamIsConsumed;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Method;

final class ResponseContentTest extends TestCase
{
    private const string CSV = "id;name\n1;Hydra\n";

    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
    }

    public function testBodyWhenBufferedThenDecodesOnce(): void
    {
        /** @Given a buffered response carrying a JSON body */
        $response = Response::from(
            response: $this->factory->createResponse()->withBody($this->factory->createStream('{"id":1}'))
        );

        /** @When decoding the body twice */
        $body = $response->body();

        /** @Then the same decoded body is returned */
        self::assertSame($body, $response->body());
    }

    public function testBodyWhenStreamedThenDecodesOnce(): void
    {
        /** @Given a streamed response carrying a JSON body */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody($this->factory->createStream('{"id":1}'))
        );

        /** @When decoding the body twice */
        $body = $response->body();

        /** @Then the same decoded body is returned */
        self::assertSame($body, $response->body());
    }

    public function testBodyWhenSynthesizedThenBuildsItOnce(): void
    {
        /** @Given a synthesized response carrying a body */
        $response = Response::with(code: Code::OK, body: ['id' => 1]);

        /** @When reading the body twice */
        $body = $response->body();

        /** @Then the same body is returned */
        self::assertSame($body, $response->body());
    }

    public function testFromWhenCsvBodyGivenThenContentIsRaw(): void
    {
        /** @Given a response carrying a CSV body */
        $psrResponse = $this->factory->createResponse()->withBody($this->factory->createStream(self::CSV));

        /** @When wrapping the PSR response */
        $response = Response::from(response: $psrResponse);

        /** @Then the raw content is the CSV as received */
        self::assertSame(self::CSV, $response->content());
    }

    public function testStreamWhenBufferedThenReadsTheContent(): void
    {
        /** @Given a buffered response carrying a CSV body */
        $response = Response::from(
            response: $this->factory->createResponse()->withBody($this->factory->createStream(self::CSV))
        );

        /** @When reading the body as a stream */
        $stream = $response->stream();

        /** @Then the stream yields the content */
        self::assertSame(self::CSV, $stream->getContents());
    }

    public function testWithWhenBodyGivenThenContentIsItsJson(): void
    {
        /** @Given a synthesized response carrying a body */
        $response = Response::with(code: Code::OK, body: ['path' => '/v1', 'ratio' => 1.0, 'city' => 'Zürich']);

        /** @When reading the raw content */
        $content = $response->content();

        /** @Then the content is the body encoded as JSON, slashes, fractions and unicode kept */
        self::assertSame('{"path":"/v1","ratio":1.0,"city":"Zürich"}', $content);
    }

    public function testWithWhenNoBodyGivenThenContentIsEmpty(): void
    {
        /** @Given a synthesized response without a body */
        $response = Response::with(code: Code::NO_CONTENT);

        /** @When reading the raw content */
        $content = $response->content();

        /** @Then the content is empty */
        self::assertSame('', $content);
    }

    public function testContentWhenStreamedThenClosesTheStream(): void
    {
        /** @Given a stream carrying a body */
        $stream = new ChunkedStream(payload: self::CSV, chunkSize: 4);

        /** @And a streamed response on that stream */
        $response = Response::streamed(response: $this->factory->createResponse()->withBody($stream));

        /** @When reading the raw content */
        $response->content();

        /** @Then the stream is closed */
        self::assertTrue($stream->isClosed());
    }

    public function testWithContentWhenCsvGivenThenBodyIsEmpty(): void
    {
        /** @Given a synthesized response carrying a CSV payload */
        $response = Response::withContent(code: Code::OK, content: self::CSV);

        /** @When reading the decoded body */
        $body = $response->body();

        /** @Then nothing decodes as JSON */
        self::assertSame([], $body->toArray());
    }

    public function testContentWhenStreamedThenReadsTheWholeBody(): void
    {
        /** @Given a streamed response on a stream yielding four bytes at a time */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody(new ChunkedStream(payload: self::CSV, chunkSize: 4))
        );

        /** @When reading the raw content */
        $content = $response->content();

        /** @Then the whole body is assembled */
        self::assertSame(self::CSV, $content);
    }

    public function testCloseWhenBodyIsAnArrayThenItStaysReadable(): void
    {
        /** @Given a synthesized response with an array body */
        $response = Response::with(code: Code::OK, body: ['id' => 1]);

        /** @When closing it */
        $response->close();

        /** @Then the content is still readable */
        self::assertSame('{"id":1}', $response->content());
    }

    public function testWithContentWhenJsonGivenThenBodyIsDecoded(): void
    {
        /** @Given a synthesized response carrying a JSON payload */
        $response = Response::withContent(code: Code::OK, content: '{"id":7}');

        /** @When reading the decoded body */
        $body = $response->body();

        /** @Then the payload is decoded */
        self::assertSame(7, $body->get(key: 'id')->toInteger());
    }

    public function testCloseWhenPsrResponseGivenThenClosesItsBody(): void
    {
        /** @Given a stream carrying a body */
        $stream = new ChunkedStream(payload: '{"id":1}', chunkSize: 8);

        /** @And a response wrapping that stream */
        $response = Response::from(response: $this->factory->createResponse()->withBody($stream));

        /** @When closing the response */
        $response->close();

        /** @Then the body stream is closed */
        self::assertTrue($stream->isClosed());
    }

    public function testStreamWhenStreamedThenReturnsTheLiveStream(): void
    {
        /** @Given a stream carrying a body */
        $stream = new ChunkedStream(payload: self::CSV, chunkSize: 4);

        /** @And a streamed response on that stream */
        $response = Response::streamed(response: $this->factory->createResponse()->withBody($stream));

        /** @When reading the body as a stream */
        $actual = $response->stream();

        /** @Then the live stream is returned */
        self::assertSame($stream, $actual);
    }

    public function testWithContentWhenHeadersGivenThenExposesThem(): void
    {
        /** @Given headers describing a CSV payload */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'text/csv']);

        /** @When synthesizing a response with a raw payload and the headers */
        $response = Response::withContent(code: Code::OK, content: self::CSV, headers: $headers);

        /** @Then the headers are exposed */
        self::assertSame('text/csv', $response->headers()->get(name: 'Content-Type'));
    }

    public function testCloseWhenSynthesizedThenContentStaysReadable(): void
    {
        /** @Given a synthesized response carrying a raw payload */
        $response = Response::withContent(code: Code::OK, content: self::CSV);

        /** @When closing the response */
        $response->close();

        /** @Then the content is still readable */
        self::assertSame(self::CSV, $response->content());
    }

    public function testStreamedWhenBuiltThenReadsNothingFromTheBody(): void
    {
        /** @Given a stream carrying a body */
        $stream = new ChunkedStream(payload: self::CSV, chunkSize: 4);

        /** @When wrapping a response on that stream without reading it */
        Response::streamed(response: $this->factory->createResponse()->withBody($stream));

        /** @Then nothing was read from the stream */
        self::assertSame([], $stream->readCalls());
    }

    public function testBodyWhenStreamedThenDecodesAndClosesTheStream(): void
    {
        /** @Given a stream carrying a JSON body */
        $stream = new ChunkedStream(payload: '{"name":"Hydra"}', chunkSize: 5);

        /** @And a streamed response on that stream */
        $response = Response::streamed(response: $this->factory->createResponse()->withBody($stream));

        /** @When reading the decoded body */
        $body = $response->body();

        /** @Then the payload is decoded */
        self::assertSame('Hydra', $body->get(key: 'name')->toString());

        /** @And the stream is closed */
        self::assertTrue($stream->isClosed());
    }

    public function testWithContentWhenNoHeadersGivenThenHeadersAreEmpty(): void
    {
        /** @Given a synthesized response without headers */
        $response = Response::withContent(code: Code::ACCEPTED, content: self::CSV);

        /** @When reading the headers */
        $headers = $response->headers();

        /** @Then no header is carried */
        self::assertSame([], $headers->toArray());
    }

    public function testFromWhenBodyExceedsTheCeilingThenClosesThePsrBody(): void
    {
        /** @Given a body */
        $body = $this->createMock(StreamInterface::class);

        /** @And it is longer than a three byte ceiling */
        $body->method('read')->willReturn('abcd');

        /** @Then the body is closed */
        $body->expects(self::once())->method('close');

        /** @And the ceiling is reported */
        $this->expectException(ResponseBodyTooLarge::class);

        /** @When wrapping a response carrying that body */
        Response::from(response: $this->factory->createResponse()->withBody($body), maxBytes: 3);
    }

    public function testStatusCodeWhenStreamedThenExposesStatusAndHeaders(): void
    {
        /** @Given a 206 response carrying a header */
        $psrResponse = $this->factory->createResponse(206)->withHeader('Content-Type', 'text/csv');

        /** @When wrapping it as a streamed response */
        $response = Response::streamed(response: $psrResponse);

        /** @Then the status is exposed */
        self::assertSame(206, $response->statusCode());

        /** @And the headers are exposed */
        self::assertSame('text/csv', $response->headers()->get(name: 'Content-Type'));

        /** @And the PSR response stays reachable */
        self::assertSame($psrResponse, $response->raw());
    }

    #[DataProvider('readableResponses')]
    public function testBodyOrFailWhenBodyIsReadableThenReturnsTheSameBody(array $expected, Response $response): void
    {
        /** @Given a response whose body can be read */
        /** @When the strict body is read */
        $body = $response->bodyOrFail();

        /** @Then it is decoded */
        self::assertSame($expected, $body->toArray());

        /** @And it is the one every later reading returns */
        self::assertSame($body, $response->body());
        self::assertSame($body, $response->bodyOrFail());
    }

    public function testStreamWhenSynthesizedWithContentThenReadsThePayload(): void
    {
        /** @Given a synthesized response carrying a CSV payload */
        $response = Response::withContent(code: Code::OK, content: self::CSV);

        /** @When reading the body as a stream */
        $stream = $response->stream();

        /** @Then the stream yields the payload */
        self::assertSame(self::CSV, (string)$stream);
    }

    public function testCloseWhenStreamedAndCalledTwiceThenClosesTheStreamOnce(): void
    {
        /** @Given a stream */
        $stream = new BrokenStream(failure: new RuntimeException('connection reset'), payload: 'id');

        /** @And a streamed response on that stream */
        $response = Response::streamed(response: $this->factory->createResponse()->withBody($stream));

        /** @And the response already closed */
        $response->close();

        /** @When closing it again */
        $response->close();

        /** @Then the stream was closed once */
        self::assertSame(1, $stream->closings());
    }

    public function testContentWhenStreamedWithoutCeilingThenAppliesTheDefault(): void
    {
        /** @Given a streamed response on a body one byte above 16 MiB */
        $response = Response::streamed(
            response: $this->factory->createResponse()
                ->withBody($this->factory->createStream(str_repeat('a', ((16 * 1024 * 1024) + 1))))
        );

        /** @Then an exception describing the default ceiling is thrown */
        $this->expectException(ResponseBodyTooLarge::class);
        $this->expectExceptionMessage('Response body exceeds the maximum of 16777216 bytes.');

        /** @When reading the raw content */
        $response->content();
    }

    public function testOrFailWhenStreamedBodyWasReadThenRaisesWithThatSameBody(): void
    {
        /** @Given a streamed failure carrying a JSON body */
        $response = Response::streamed(
            response: $this->factory->createResponse(404)
                ->withBody(new ChunkedStream(payload: '{"error":"not found"}', chunkSize: 5))
        );

        /** @And its body already read */
        $body = $response->body();

        try {
            /** @When asserting a success on it */
            $response->orFail();
            self::fail('HttpResponseUnsuccessful was expected.');
        } catch (HttpResponseUnsuccessful $failure) {
            /** @Then the exception carries the body already read */
            self::assertSame($body, $failure->body());
        }
    }

    public function testBodyWhenAnIntegerIsAboveTheNativeRangeThenKeepsItsDigits(): void
    {
        /** @Given a response with an integer above the native range */
        $response = Response::withContent(
            code: Code::OK,
            content: '{"id":18446744073709551615}',
            headers: Headers::empty()
        );

        /** @When the integer is read */
        $id = $response->body()->get(key: 'id');

        /** @Then its text keeps every digit */
        self::assertSame('18446744073709551615', $id->toString());
    }

    public function testContentWhenStreamedAndReadTwiceThenReturnsTheSameContent(): void
    {
        /** @Given a streamed response carrying a CSV body */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody(new ChunkedStream(payload: self::CSV, chunkSize: 4))
        );

        /** @And its content already read once */
        $response->content();

        /** @When reading the content again */
        $content = $response->content();

        /** @Then the same content is returned */
        self::assertSame(self::CSV, $content);
    }

    public function testContentWhenStreamedBodyExceedsCeilingThenClosesTheStream(): void
    {
        /** @Given a stream */
        $stream = $this->createMock(StreamInterface::class);

        /** @And it yields more bytes than a three byte ceiling */
        $stream->method('read')->willReturn(self::CSV);

        /** @And a streamed response on that stream, under that ceiling */
        $response = Response::streamed(response: $this->factory->createResponse()->withBody($stream), maxBytes: 3);

        /** @Then the stream is closed */
        $stream->expects(self::once())->method('close');

        /** @And the read raises an exception telling the body is too large */
        $this->expectException(ResponseBodyTooLarge::class);

        /** @When the content is read */
        $response->content();
    }

    public function testBodyWhenStreamedAndContentWasReadThenDecodesTheSameContent(): void
    {
        /** @Given a streamed response carrying a JSON body */
        $response = Response::streamed(
            response: $this->factory->createResponse()
                ->withBody(new ChunkedStream(payload: '{"name":"Hydra"}', chunkSize: 5))
        );

        /** @And its content already read */
        $response->content();

        /** @When decoding the body */
        $body = $response->body();

        /** @Then the body decodes the content already read */
        self::assertSame(['name' => 'Hydra'], $body->toArray());
    }

    public function testContentWhenSynthesizedBodyCarriesAValueThenItKeepsItsState(): void
    {
        /** @Given a synthesized response whose body carries a value with private state */
        $response = Response::with(code: Code::OK, body: ['fee' => new Fee(cents: 5)]);

        /** @When reading the raw content */
        $content = $response->content();

        /** @Then the value is written with its state */
        self::assertSame('{"fee":{"cents":5}}', $content);
    }

    public function testContentWhenTheStreamRaisesAnHttpExceptionThenItIsNotReplaced(): void
    {
        /** @Given a failure that is already an exception of the library */
        $failure = HttpNetworkFailed::from(url: 'https://a.b', method: Method::GET, reason: 'connection reset');

        /** @And a streamed response whose stream raises it */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody(new BrokenStream(failure: $failure, payload: 'id'))
        );

        /** @Then that failure is raised */
        $this->expectExceptionObject($failure);

        /** @When reading the raw content */
        $response->content();
    }

    #[DataProvider('contentsThatAreNotJson')]
    public function testBodyOrFailWhenContentIsNotJsonThenThrowsResponseBodyIsNotJson(string $content): void
    {
        /** @Given a response whose body is not a JSON object or array */
        $response = Response::withContent(code: Code::OK, content: $content, headers: Headers::empty());

        /** @And its lenient body was already read */
        $response->body();

        /** @Then an exception that does not carry the body is raised */
        $this->expectException(ResponseBodyIsNotJson::class);
        $this->expectExceptionMessage('Response body is not a JSON object or array.');

        /** @When the strict body is read */
        $response->bodyOrFail();
    }

    public function testContentWhenTheConnectionFailsThenThrowsResponseBodyIsIncomplete(): void
    {
        /** @Given a failure of the connection naming a URL with a secret */
        $failure = new RuntimeException('Reset by https://files.example.com/records.csv?token=SECRET');

        /** @And a streamed response whose connection fails after its first bytes */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody(new BrokenStream(failure: $failure, payload: 'id'))
        );

        try {
            /** @When reading the raw content */
            $response->content();
            self::fail('ResponseBodyIsIncomplete was expected.');
        } catch (ResponseBodyIsIncomplete $exception) {
            /** @Then the message tells the reason without the secret */
            self::assertSame(
                'Response body could not be read to its end: Reset by https://files.example.com/records.csv',
                $exception->getMessage()
            );

            /** @And the original failure is preserved */
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    public function testContentWhenTheStreamWasDetachedThenThrowsResponseStreamIsClosed(): void
    {
        /** @Given a streamed response */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody($this->factory->createStream(self::CSV))
        );

        /** @And its stream detached by hand */
        $response->stream()->detach();

        /** @Then an exception telling the stream is closed is raised */
        $this->expectException(ResponseStreamIsClosed::class);

        /** @When reading the raw content */
        $response->content();
    }

    public function testStreamWhenStreamedContentWasReadThenThrowsResponseStreamIsConsumed(): void
    {
        /** @Given a streamed response carrying a CSV body */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody(new ChunkedStream(payload: self::CSV, chunkSize: 4))
        );

        /** @And its content already read */
        $response->content();

        /** @Then an exception telling the stream was consumed is thrown */
        $this->expectException(ResponseStreamIsConsumed::class);
        $this->expectExceptionMessage(
            'The response stream was read whole and closed. Read it through content() or body().'
        );

        /** @When asking for the stream */
        $response->stream();
    }

    public function testContentWhenStreamedBodyExceedsCeilingThenThrowsResponseBodyTooLarge(): void
    {
        /** @Given a streamed response with a ceiling of seven bytes */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody($this->factory->createStream(self::CSV)),
            maxBytes: 7
        );

        /** @Then an exception describing the crossed ceiling is thrown */
        $this->expectException(ResponseBodyTooLarge::class);
        $this->expectExceptionMessage('Response body exceeds the maximum of 7 bytes.');

        /** @When reading the raw content */
        $response->content();
    }

    public function testStreamWhenStreamedResponseWasClosedThenThrowsResponseStreamIsClosed(): void
    {
        /** @Given a streamed response carrying a CSV body */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody($this->factory->createStream(self::CSV))
        );

        /** @And the response closed before its body was read */
        $response->close();

        /** @Then an exception telling the stream is closed is thrown */
        $this->expectException(ResponseStreamIsClosed::class);

        /** @When asking for the stream */
        $response->stream();
    }

    public function testContentWhenStreamedResponseWasClosedThenThrowsResponseStreamIsClosed(): void
    {
        /** @Given a streamed response carrying a CSV body */
        $response = Response::streamed(
            response: $this->factory->createResponse()->withBody($this->factory->createStream(self::CSV))
        );

        /** @And the response closed before its body was read */
        $response->close();

        /** @Then an exception telling the stream is closed is thrown */
        $this->expectException(ResponseStreamIsClosed::class);
        $this->expectExceptionMessage('The response stream is closed and its body was not read whole.');

        /** @When reading the content */
        $response->content();
    }

    public function testContentWhenTheConnectionFailedBeforeThenThrowsResponseStreamIsClosed(): void
    {
        /** @Given a stream whose connection fails after its first bytes */
        $stream = new BrokenStream(failure: new RuntimeException('connection reset'), payload: 'id');

        /** @And a streamed response on that stream */
        $response = Response::streamed(response: $this->factory->createResponse()->withBody($stream));

        /** @And its first read failed */
        try {
            $response->content();
        } catch (ResponseBodyIsIncomplete) {
            self::assertSame(1, $stream->closings());
        }

        /** @Then an exception telling the stream is closed is raised */
        $this->expectException(ResponseStreamIsClosed::class);

        /** @When reading the content again */
        $response->content();
    }

    public function testStreamWhenSynthesizedBodyCannotBeEncodedThenThrowsResponseBodyIsNotEncodable(): void
    {
        /** @Given a synthesized response carrying a body JSON cannot encode */
        $response = Response::with(code: Code::OK, body: ['ratio' => NAN]);

        /** @Then an exception telling the body cannot be encoded is thrown */
        $this->expectException(ResponseBodyIsNotEncodable::class);

        /** @When asking for the stream */
        $response->stream();
    }

    public function testContentWhenSynthesizedBodyCannotBeEncodedThenThrowsResponseBodyIsNotEncodable(): void
    {
        /** @Given a synthesized response carrying a body JSON cannot encode */
        $response = Response::with(code: Code::OK, body: ['ratio' => INF]);

        /** @Then an exception telling the body cannot be encoded is thrown */
        $this->expectException(ResponseBodyIsNotEncodable::class);
        $this->expectExceptionMessage('Response body cannot be encoded as JSON: Inf and NaN cannot be JSON encoded.');

        /** @When reading the raw content */
        $response->content();
    }

    public static function readableResponses(): array
    {
        $factory = new Psr17Factory();
        $message = $factory->createResponse();
        $json = $factory->createResponse()->withBody($factory->createStream('{"id":1}'));

        return [
            'empty'       => [[], Response::from(response: $message)],
            'buffered'    => [['id' => 1], Response::from(response: $json)],
            'streamed'    => [['id' => 1], Response::streamed(response: $json)],
            'synthesized' => [['id' => 1], Response::with(code: Code::OK, body: ['id' => 1])]
        ];
    }

    public static function contentsThatAreNotJson(): array
    {
        return [
            'an HTML page'         => ['<html>Bad Gateway</html>'],
            'a scalar document'    => ['"ok"'],
            'a truncated document' => ['{"id":1,"name":"Hyd']
        ];
    }
}
