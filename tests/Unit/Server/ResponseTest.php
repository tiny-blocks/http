<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Server;

use Closure;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Test\TinyBlocks\Http\Models\Amount;
use Test\TinyBlocks\Http\Models\Charge;
use Test\TinyBlocks\Http\Models\Color;
use Test\TinyBlocks\Http\Models\Currency;
use Test\TinyBlocks\Http\Models\Draft;
use Test\TinyBlocks\Http\Models\Dragon;
use Test\TinyBlocks\Http\Models\Fee;
use Test\TinyBlocks\Http\Models\Fees;
use Test\TinyBlocks\Http\Models\Order;
use Test\TinyBlocks\Http\Models\Product;
use Test\TinyBlocks\Http\Models\Products;
use Test\TinyBlocks\Http\Models\Receipt;
use Test\TinyBlocks\Http\Models\Reference;
use Test\TinyBlocks\Http\Models\Status;
use TinyBlocks\Http\Charset;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Exceptions\BodyTypeIsUnsupported;
use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Exceptions\StatusCodeIsOutOfRange;
use TinyBlocks\Http\Link;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\Http\Server\Response;
use TinyBlocks\Time\Instant;

final class ResponseTest extends TestCase
{
    public function testGetBodyWhenEmptyThenIsAtEof(): void
    {
        /** @Given a response without a body */
        $stream = Response::noContent()->getBody();

        /** @When inspecting EOF before reading */
        $eof = $stream->eof();

        /** @Then there is nothing to read */
        self::assertTrue($eof);
    }

    public function testGetBodyWhenDetachedThenSizeIsNull(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When detaching the underlying resource */
        $stream->detach();

        /** @Then the size collapses to null */
        self::assertNull($stream->getSize());
    }

    public function testGetBodyWhenClosedThenIsNotReadable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When the stream is closed */
        $stream->close();

        /** @Then the stream is no longer readable */
        self::assertFalse($stream->isReadable());
    }

    public function testGetBodyWhenClosedThenIsNotSeekable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When the stream is closed */
        $stream->close();

        /** @Then the stream is no longer seekable */
        self::assertFalse($stream->isSeekable());
    }

    public function testGetBodyWhenClosedThenIsNotWritable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When the stream is closed */
        $stream->close();

        /** @Then the stream is no longer writable */
        self::assertFalse($stream->isWritable());
    }

    public function testGetBodyWhenClosedThenEofReturnsTrue(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When the stream is closed */
        $stream->close();

        /** @Then nothing is left to read */
        self::assertTrue($stream->eof());
    }

    public function testGetBodyWhenClosedThenReportsNullSize(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When the stream is closed */
        $stream->close();

        /** @Then the stream reports null size */
        self::assertNull($stream->getSize());
    }

    public function testGetBodyWhenDetachedThenEofReturnsTrue(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When detaching the underlying resource */
        $stream->detach();

        /** @Then nothing is left to read */
        self::assertTrue($stream->eof());
    }

    public function testGetBodyWhenInvokedThenStreamIsReadable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When inspecting the stream */
        $isReadable = $stream->isReadable();

        /** @Then the stream is readable */
        self::assertTrue($isReadable);
    }

    public function testGetBodyWhenInvokedThenStreamIsSeekable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When inspecting the stream */
        $isSeekable = $stream->isSeekable();

        /** @Then the stream is seekable */
        self::assertTrue($isSeekable);
    }

    public function testGetBodyWhenInvokedThenStreamIsWritable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When inspecting the stream */
        $isWritable = $stream->isWritable();

        /** @Then the stream is writable */
        self::assertTrue($isWritable);
    }

    public function testGetBodyWhenDetachedTwiceThenReturnsNull(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And its resource already detached */
        $stream->detach();

        /** @When detaching it again */
        $resource = $stream->detach();

        /** @Then there is no resource left */
        self::assertNull($resource);
    }

    #[DataProvider('acceptedSeeks')]
    public function testGetBodyWhenSeekedThenMovesToThePosition(int $offset, int $whence, int $expected): void
    {
        /** @Given a response with a body of ten bytes */
        $stream = Response::ok(body: 'Drakengard')->getBody();

        /** @And its first four bytes read */
        $stream->read(4);

        /** @When seeking */
        $stream->seek($offset, $whence);

        /** @Then the position is the one asked */
        self::assertSame($expected, $stream->tell());
    }

    #[DataProvider('writes')]
    public function testGetBodyWhenWrittenThenHoldsTheNewContent(
        int $position,
        string $written,
        string $expected,
        int $expectedPosition
    ): void {
        /** @Given a response with a body */
        $stream = Response::ok(body: 'Hydra')->getBody();

        /** @And its position moved */
        $stream->seek($position);

        /** @When writing */
        $length = $stream->write($written);

        /** @Then the number of bytes written is returned */
        self::assertSame(strlen($written), $length);

        /** @And the position follows them */
        self::assertSame($expectedPosition, $stream->tell());

        /** @And the content has them */
        self::assertSame($expected, (string)$stream);
    }

    #[DataProvider('jsonDeclaringBodies')]
    public function testOkWhenTheBodyDeclaresItsJsonThenWritesIt(mixed $body, string $expected): void
    {
        /** @Given a body that declares its JSON */
        /** @When a response is created with it */
        $response = Response::ok(body: $body);

        /** @Then the declared JSON is written */
        self::assertSame($expected, (string)$response->getBody());
    }

    public function testGetBodyWhenDetachedThenIsNoLongerReadable(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When detaching the underlying resource */
        $stream->detach();

        /** @Then the stream is no longer readable */
        self::assertFalse($stream->isReadable());
    }

    public function testWithBodyWhenInvokedThenReplacesBodyContent(): void
    {
        /** @Given an HTTP response without body */
        $response = Response::ok(body: null);

        /** @And a fresh PSR-7 stream carrying the replacement bytes */
        $replacement = new Psr17Factory()->createStream('This is a new body');

        /** @When the body is replaced */
        $actual = $response->withBody($replacement);

        /** @Then the response body matches the new content */
        self::assertSame('This is a new body', $actual->getBody()->__toString());
    }

    public function testGetBodyWhenContentsReadThenStreamReachesEof(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When reading all contents to advance the cursor */
        $stream->getContents();

        /** @Then EOF is signaled */
        self::assertTrue($stream->eof());
    }

    public function testGetBodyWhenSeekedPastTheEndThenReadsNothing(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: 'Hydra')->getBody();

        /** @And its position past the end */
        $stream->seek(8);

        /** @When reading */
        $chunk = $stream->read(4);

        /** @Then there is nothing to read */
        self::assertSame('', $chunk);

        /** @And the position is kept */
        self::assertSame(8, $stream->tell());
    }

    public function testGetBodyWhenClosedTwiceThenSecondCloseIsANoOp(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And the stream is already closed */
        $stream->close();

        /** @When closing the stream a second time */
        $stream->close();

        /** @Then the stream remains detached and reports null size */
        self::assertNull($stream->getSize());
    }

    public function testOkWhenContentTypeGivenThenReplacesTheDefault(): void
    {
        /** @Given a media type the caller chose */
        $contentType = ContentType::textPlain(charset: Charset::UTF_8);

        /** @When the response is created with it */
        $actual = Response::ok('Hydra', $contentType);

        /** @Then the caller wins and no second media type is appended */
        self::assertSame(['text/plain; charset=utf-8'], $actual->getHeader('Content-Type'));
    }

    public function testWithStatusWhenTheResponseHasABodyThenKeepsIt(): void
    {
        /** @Given a response with a body */
        $response = Response::ok(body: ['id' => 1]);

        /** @When its status becomes one without content */
        $updated = $response->withStatus(304);

        /** @Then the body and the headers are the ones it had */
        self::assertSame('{"id":1}', (string)$updated->getBody());
        self::assertSame($response->getHeaders(), $updated->getHeaders());
    }

    public function testGetBodyWhenSeekedToOffsetThenTellMatchesOffset(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When seeking past the opening brace */
        $stream->seek(1);

        /** @Then the position reports the requested offset */
        self::assertSame(1, $stream->tell());
    }

    public function testGetBodyWhenClosedThenReadRaisesNonReadableError(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And the stream is closed */
        $stream->close();

        /** @Then reading raises a non-readable error */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stream is not readable.');

        /** @When reading from the closed stream */
        $stream->read(1);
    }

    public function testGetBodyWhenClosedThenSeekRaisesNonSeekableError(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And the stream is closed */
        $stream->close();

        /** @Then seeking raises a non-seekable error */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stream is not seekable.');

        /** @When seeking on the closed stream */
        $stream->seek(0);
    }

    public function testOkWhenBodyGivenThenReturnsResponseWithStatus200(): void
    {
        /** @Given a body with data */
        $body = ['id' => PHP_INT_MAX, 'name' => 'Drakengard Firestorm', 'type' => 'Dragon', 'weight' => 6000.00];

        /** @When the response is created with the body */
        $actual = Response::ok(body: $body);

        /** @Then the response carries the body encoded as JSON and a 200 status */
        self::assertSame(json_encode($body, JSON_PRESERVE_ZERO_FRACTION), $actual->getBody()->__toString());
        self::assertSame(Code::OK->value, $actual->getStatusCode());
        self::assertTrue(Code::isSuccessCode(code: $actual->getStatusCode()));
        self::assertSame(Code::OK->message(), $actual->getReasonPhrase());
        self::assertSame(['Content-Type' => ['application/json; charset=utf-8']], $actual->getHeaders());
    }

    #[DataProvider('statusesWithoutContent')]
    public function testFromWhenTheStatusCannotHaveContentThenWritesNone(Code $code): void
    {
        /** @Given a status whose responses cannot have content */

        /** @When a response is created with a body for it */
        $response = Response::from(body: ['id' => 1], code: $code);

        /** @Then the body is empty */
        self::assertSame('', (string)$response->getBody());
        self::assertSame($code->value, $response->getStatusCode());

        /** @And no media type is announced */
        self::assertSame([], $response->getHeaders());
    }

    #[DataProvider('readingsOfAClosedStream')]
    public function testGetBodyWhenClosedThenTheFailureIsAnHttpException(Closure $reading): void
    {
        /** @Given the stream of a response */
        $stream = Response::ok(body: ['id' => 1])->getBody();

        /** @And the stream is closed */
        $stream->close();

        /** @Then the failure is one of the library */
        $this->expectException(HttpException::class);

        /** @When the stream is used */
        $reading($stream);
    }

    public function testGetBodyWhenClosedThenWriteRaisesNonWritableError(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And the stream is closed */
        $stream->close();

        /** @Then writing raises a non-writable error */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stream is not writable.');

        /** @When writing to the closed stream */
        $stream->write('payload');
    }

    public function testGetBodyWhenDetachedThenReturnsUnderlyingResource(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When detaching the underlying resource */
        $resource = $stream->detach();

        /** @Then the returned value is a resource */
        self::assertIsResource($resource);
    }

    public function testGetBodyWhenInvokedThenStreamStartsAtPositionZero(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When inspecting position before reading */
        $tell = $stream->tell();

        /** @Then the position starts at zero */
        self::assertSame(0, $tell);
    }

    public function testGetBodyWhenSizeRequestedThenMatchesPayloadLength(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When asking the stream for its size */
        $size = $stream->getSize();

        /** @Then the size matches the encoded payload length */
        self::assertSame(strlen('{"name":"Hydra"}'), $size);
    }

    #[DataProvider('arraysWithObjects')]
    public function testOkWhenAnArrayCarriesObjectsThenNoneLosesItsState(array $body, string $expected): void
    {
        /** @Given an array carrying objects */
        /** @When a response is created with it */
        $response = Response::ok(body: $body);

        /** @Then each object is written with what it shows or declares */
        self::assertSame($expected, (string)$response->getBody());
    }

    public function testGetBodyWhenReadInChunksThenReturnsContentSegments(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When reading a small chunk from the beginning */
        $chunk = $stream->read(4);

        /** @Then the chunk matches the leading bytes of the encoded payload */
        self::assertSame('{"na', $chunk);
    }

    public function testFromWhenAContentTypeIsGivenForNoContentThenKeepsIt(): void
    {
        /** @Given a media type for a revalidated page */
        $contentType = ContentType::textHtml();

        /** @When a response without content is created with it */
        $response = Response::from(null, Code::NOT_MODIFIED, $contentType);

        /** @Then the given type is announced */
        self::assertSame(['Content-Type' => ['text/html']], $response->getHeaders());
    }

    public function testGetBodyWhenDetachedThenTheResourceKeepsThePosition(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: 'Drakengard')->getBody();

        /** @And its first six bytes read */
        $stream->read(6);

        /** @When detaching the resource */
        $resource = $stream->detach();

        /** @Then the resource gives the rest of the body */
        self::assertSame('gard', stream_get_contents($resource));

        /** @And the whole body from the start */
        self::assertSame('Drakengard', stream_get_contents($resource, null, 0));
    }

    public function testGetBodyWhenPartlyReadThenGetContentsReturnsTheRest(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: 'Drakengard')->getBody();

        /** @And its first six bytes read */
        $stream->read(6);

        /** @When reading the contents */
        $contents = $stream->getContents();

        /** @Then the rest of the body is returned */
        self::assertSame('gard', $contents);

        /** @And the position is at the end */
        self::assertSame(10, $stream->tell());
    }

    public function testGetBodyWhenTheResponseIsSerializedThenKeepsTheBody(): void
    {
        /** @Given a response with a body */
        $response = Response::ok(body: ['name' => 'Hydra']);

        /** @And its first byte read */
        $response->getBody()->read(1);

        /** @When the response is serialized and restored */
        $restored = unserialize(serialize($response));

        /** @Then it is a response again */
        self::assertInstanceOf(ResponseInterface::class, $restored);

        /** @And the position is the same */
        self::assertSame(1, $restored->getBody()->tell());

        /** @And the body too */
        self::assertSame('{"name":"Hydra"}', (string)$restored->getBody());
    }

    public function testOkWhenTheBodyCarriesADeepObjectThenItKeepsItsState(): void
    {
        /** @Given a body nested 64 levels above an object */
        $body = array_reduce(
            range(1, 64),
            static fn(mixed $nested): array => [$nested],
            new Fee(cents: 5)
        );

        /** @When a response is created with it */
        $response = Response::ok(body: $body);

        /** @Then the object is written with its state */
        self::assertStringContainsString('[{"cents":5}]', (string)$response->getBody());
    }

    public function testConstructWhenFacadeIsStaticThenForbidsInstantiation(): void
    {
        /** @Given the reflection of the public Response façade */
        $reflection = new ReflectionClass(Response::class);

        /** @And the constructor reflected from that class */
        $constructor = $reflection->getMethod('__construct');

        /** @When invoking the empty private constructor on a bare instance */
        $constructor->invoke($reflection->newInstanceWithoutConstructor());

        /** @Then the constructor is private to prevent direct instantiation */
        self::assertTrue($constructor->isPrivate());
    }

    public function testGetBodyWhenClosedThenTellRaisesMissingResourceError(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And the stream is closed */
        $stream->close();

        /** @Then telling the position raises a missing-resource error */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No resource available.');

        /** @When asking for the position */
        $stream->tell();
    }

    public function testGetBodyWhenInvokedThenStreamIsNotAtEofBeforeReading(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When inspecting EOF before reading */
        $eof = $stream->eof();

        /** @Then EOF is not yet reached */
        self::assertFalse($eof);
    }

    #[DataProvider('resources')]
    public function testOkWhenAResourceGivenThenThrowsBodyTypeIsUnsupported(mixed $body, string $message): void
    {
        /** @Given a resource, which has no JSON */
        /** @Then an exception naming the type is raised */
        $this->expectException(BodyTypeIsUnsupported::class);
        $this->expectExceptionMessage($message);

        /** @When creating a response with it */
        Response::ok(body: $body);
    }

    public function testCreatedWhenBodyGivenThenReturnsResponseWithStatus201(): void
    {
        /** @Given a body with data */
        $body = ['id' => 1, 'name' => 'New Resource', 'type' => 'Item', 'weight' => 100.00];

        /** @When the response is created with the body */
        $actual = Response::created(body: $body);

        /** @Then the response carries the body and a 201 status */
        self::assertSame(json_encode($body, JSON_PRESERVE_ZERO_FRACTION), $actual->getBody()->__toString());
        self::assertSame(Code::CREATED->value, $actual->getStatusCode());
        self::assertTrue(Code::isSuccessCode(code: $actual->getStatusCode()));
        self::assertSame(Code::CREATED->message(), $actual->getReasonPhrase());
    }

    public function testAcceptedWhenBodyGivenThenReturnsResponseWithStatus202(): void
    {
        /** @Given a body with data */
        $body = ['id' => 1, 'status' => 'Processing'];

        /** @When the response is created with the body */
        $actual = Response::accepted(body: $body);

        /** @Then the response carries the body and a 202 status */
        self::assertSame(json_encode($body, JSON_PRESERVE_ZERO_FRACTION), $actual->getBody()->__toString());
        self::assertSame(Code::ACCEPTED->value, $actual->getStatusCode());
        self::assertTrue(Code::isSuccessCode(code: $actual->getStatusCode()));
        self::assertSame(Code::ACCEPTED->message(), $actual->getReasonPhrase());
    }

    public function testConflictWhenBodyGivenThenReturnsResponseWithStatus409(): void
    {
        /** @Given a body with conflict details */
        $body = ['error' => 'Conflict', 'message' => 'There is a conflict with the current state of the resource.'];

        /** @When the response is created with the body */
        $actual = Response::conflict(body: $body);

        /** @Then the status is 409 */
        self::assertSame(Code::CONFLICT->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testGetBodyWhenReadLengthIsZeroThenRaisesNonReadableError(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @Then reading raises a non-readable error */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stream is not readable.');

        /** @When reading with a non-positive length */
        $stream->read(0);
    }

    public function testNoContentWhenInvokedThenReturnsEmptyBodyWithStatus204(): void
    {
        /** @When the response is created without body */
        $actual = Response::noContent();

        /** @Then the body is empty, and the status is 204 */
        self::assertEmpty($actual->getBody()->__toString());
        self::assertSame(Code::NO_CONTENT->value, $actual->getStatusCode());
        self::assertTrue(Code::isSuccessCode(code: $actual->getStatusCode()));
        self::assertSame(Code::NO_CONTENT->message(), $actual->getReasonPhrase());
    }

    public function testNotFoundWhenBodyGivenThenReturnsResponseWithStatus404(): void
    {
        /** @Given a body with error details */
        $body = ['error' => 'Not found', 'message' => 'The requested resource could not be found.'];

        /** @When the response is created with the body */
        $actual = Response::notFound(body: $body);

        /** @Then the status is 404 */
        self::assertSame(Code::NOT_FOUND->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    #[DataProvider('bodyProviderData')]
    public function testOkWhenAnyBodyShapeGivenThenSerializesToExpectedString(mixed $body, string $expected): void
    {
        /** @Given the body contains the provided data */
        /** @When we create an HTTP response with the given body */
        $actual = Response::ok(body: $body);

        /** @Then the body matches the expected output */
        self::assertSame($expected, $actual->getBody()->__toString());
    }

    public function testOkWhenUnrelatedHeaderGivenThenKeepsDefaultContentType(): void
    {
        /** @Given a header that says nothing about the media type */
        $link = Link::to(uri: '/dragons?page=2', relation: LinkRelation::NEXT);

        /** @When the response is created with that header alongside a body */
        $actual = Response::ok(['name' => 'Hydra'], $link);

        /** @Then the header is carried */
        self::assertSame(['</dragons?page=2>; rel="next"'], $actual->getHeader('Link'));

        /** @And the default Content-Type survives, because the body is still JSON */
        self::assertSame(['application/json; charset=utf-8'], $actual->getHeader('Content-Type'));
    }

    public function testForbiddenWhenBodyGivenThenReturnsResponseWithStatus403(): void
    {
        /** @Given a body with error details */
        $body = ['error' => 'Forbidden', 'message' => 'You do not have permission to access this resource.'];

        /** @When the response is created with the body */
        $actual = Response::forbidden(body: $body);

        /** @Then the status is 403 */
        self::assertSame(Code::FORBIDDEN->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testGetBodyWhenClosedThenGetContentsRaisesNonReadableError(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @And the stream is closed */
        $stream->close();

        /** @Then reading the contents raises a non-readable error */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stream is not readable.');

        /** @When asking for the full contents */
        $stream->getContents();
    }

    public function testGetBodyWhenMetadataRequestedThenDescribesAMemoryStream(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: 'Hydra')->getBody();

        /** @When asking for the full metadata map */
        $metadata = $stream->getMetadata();

        /** @Then it is the one of a stream in memory */
        self::assertSame([
            'timed_out'    => false,
            'blocked'      => true,
            'eof'          => false,
            'wrapper_type' => 'PHP',
            'stream_type'  => 'MEMORY',
            'mode'         => 'w+b',
            'unread_bytes' => 0,
            'seekable'     => true,
            'uri'          => 'php://memory'
        ], $metadata);
    }

    public function testGetBodyWhenMetadataRequestedWithoutKeyThenReturnsArray(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When asking for the full metadata map */
        $metadata = $stream->getMetadata();

        /** @Then the metadata is exposed as an array */
        self::assertIsArray($metadata);
    }

    public function testNoContentWhenUnrelatedHeaderGivenThenAddsNoContentType(): void
    {
        /** @Given a header that says nothing about the media type */
        $link = Link::to(uri: '/dragons?page=2', relation: LinkRelation::NEXT);

        /** @When a bodiless response is created with that header */
        $actual = Response::noContent($link);

        /** @Then the header is carried and no media type is invented for the absent body */
        self::assertSame(['</dragons?page=2>; rel="next"'], $actual->getHeader('Link'));
        self::assertSame([], $actual->getHeader('Content-Type'));
    }

    public function testBadGatewayWhenBodyGivenThenReturnsResponseWithStatus502(): void
    {
        /** @Given a body with upstream failure details */
        $body = ['error' => 'Bad Gateway', 'message' => 'The upstream server returned an invalid response.'];

        /** @When the response is created with the body */
        $actual = Response::badGateway(body: $body);

        /** @Then the status is 502 */
        self::assertSame(Code::BAD_GATEWAY->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testBadRequestWhenBodyGivenThenReturnsResponseWithStatus400(): void
    {
        /** @Given a body with error details */
        $body = ['error' => 'Invalid request', 'message' => 'The request body is malformed.'];

        /** @When the response is created with the body */
        $actual = Response::badRequest(body: $body);

        /** @Then the status is 400 */
        self::assertSame(Code::BAD_REQUEST->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    #[DataProvider('invalidTextBodies')]
    public function testOkWhenTextIsNotValidUtf8ThenReplacesOnlyTheInvalidBytes(mixed $body, string $expected): void
    {
        /** @Given a body carrying text that is not valid UTF-8 */
        /** @When a response is created with it */
        $response = Response::ok(body: $body);

        /** @Then the invalid bytes are replaced, and the rest is kept */
        self::assertSame($expected, (string)$response->getBody());
    }

    public function testWithStatusWhenInvokedThenReturnsResponseWithUpdatedCode(): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @When calling withStatus with a new code */
        $updated = $response->withStatus(Code::OK->value);

        /** @Then the returned response reflects the new status code */
        self::assertSame(Code::OK->value, $updated->getStatusCode());
    }

    public function testGetBodyWhenMetadataKeyRequestedAfterCloseThenReturnsNull(): void
    {
        /** @Given a closed response stream */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();
        $stream->close();

        /** @When asking for a specific metadata key */
        $value = $stream->getMetadata('mode');

        /** @Then null is returned */
        self::assertNull($value);
    }

    #[DataProvider('statusesOutOfRange')]
    public function testWithStatusWhenCodeIsOutOfRangeThenStatusCodeIsOutOfRange(int $code): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @Then an exception naming the range is raised */
        $template = 'Status code <%d> is out of range. It must be from 100 to 599.';
        $this->expectException(StatusCodeIsOutOfRange::class);
        $this->expectExceptionMessage(sprintf($template, $code));

        /** @When a status outside of it is given */
        $response->withStatus($code);
    }

    #[DataProvider('responseFromProvider')]
    public function testFromWhenCodeAndBodyGivenThenRendersBodyWithMatchingStatus(
        Code $code,
        mixed $body,
        string $expectedBody
    ): void {
        /** @Given a specific status code and body */
        /** @When creating the HTTP response via the generic from method */
        $actual = Response::from(body: $body, code: $code);

        /** @Then the protocol version is "1.1" */
        self::assertSame('1.1', $actual->getProtocolVersion());

        /** @And the body of the response matches the expected output */
        self::assertSame($expectedBody, $actual->getBody()->__toString());

        /** @And the status code matches the provided code */
        self::assertSame($code->value, $actual->getStatusCode());
        self::assertTrue(Code::isValidCode(code: $actual->getStatusCode()));

        /** @And the reason phrase matches the code message */
        self::assertSame($code->message(), $actual->getReasonPhrase());

        /** @And the default Content-Type is application/json; charset=utf-8 */
        self::assertSame(['Content-Type' => ['application/json; charset=utf-8']], $actual->getHeaders());
    }

    public function testOkWhenArbitraryObjectGivenThenThrowsBodyTypeIsUnsupported(): void
    {
        /** @Given an arbitrary object that is not a Serializable, BackedEnum, or UnitEnum */
        $body = new Dragon(name: 'Drakengard Firestorm', weight: 6000.0);

        /** @Then an exception indicating the body type is unsupported is thrown */
        $this->expectException(BodyTypeIsUnsupported::class);
        $this->expectExceptionMessage('Response body type <Test\TinyBlocks\Http\Models\Dragon> is not supported');

        /** @When creating a response with the arbitrary object */
        Response::ok(body: $body);
    }

    public function testUnauthorizedWhenBodyGivenThenReturnsResponseWithStatus401(): void
    {
        /** @Given a body with error details */
        $body = ['error' => 'Unauthorized', 'message' => 'Authentication is required.'];

        /** @When the response is created with the body */
        $actual = Response::unauthorized(body: $body);

        /** @Then the status is 401 */
        self::assertSame(Code::UNAUTHORIZED->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testGetBodyWhenStreamWrittenAdditionalDataThenReturnsByteCount(): void
    {
        /** @Given a response stream positioned at end-of-file */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();
        $stream->seek(0, SEEK_END);

        /** @When appending one byte via the StreamInterface write() */
        $written = $stream->write('+');

        /** @Then the write returns the byte count */
        self::assertSame(1, $written);
    }

    #[DataProvider('acceptedStatuses')]
    public function testWithStatusWhenCodeIsWithinTheRangeThenTheResponseCarriesIt(int $code, string $expected): void
    {
        /** @Given an HTTP response */
        $response = Response::noContent();

        /** @When a status within the range is given */
        $updated = $response->withStatus($code);

        /** @Then the response carries it */
        self::assertSame($code, $updated->getStatusCode());

        /** @And its reason phrase is empty when the Code enum does not name it */
        self::assertSame($expected, $updated->getReasonPhrase());
    }

    public function testGetBodyWhenMetadataRequestedAfterCloseThenReturnsEmptyArray(): void
    {
        /** @Given a closed response stream */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();
        $stream->close();

        /** @When asking for the full metadata map */
        $metadata = $stream->getMetadata();

        /** @Then an empty array is returned */
        self::assertSame([], $metadata);
    }

    #[DataProvider('refusedSeeks')]
    public function testGetBodyWhenSeekedOutsideTheStreamThenRaisesNonSeekableError(
        int $offset,
        int $whence,
        string $message
    ): void {
        /** @Given a response with a body of ten bytes */
        $stream = Response::ok(body: 'Drakengard')->getBody();

        /** @And its first four bytes read */
        $stream->read(4);

        /** @Then a non-seekable error naming the position is raised */
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        /** @When seeking to a position that cannot exist */
        $stream->seek($offset, $whence);
    }

    public function testOkWhenAnArrayCarriesASerializableValueThenItsOwnFormIsWritten(): void
    {
        /** @Given an array carrying a value that knows its JSON form */
        $body = ['created_at' => Instant::fromString(value: '2026-12-09T12:00:00+00:00')];

        /** @When a response is created with it */
        $response = Response::ok(body: $body);

        /** @Then the value is written in that form */
        self::assertSame('{"created_at":"2026-12-09T12:00:00+00:00"}', (string)$response->getBody());
    }

    #[DataProvider('unencodableBodies')]
    public function testOkWhenBodyCannotBeEncodedThenThrowsResponseBodyIsNotEncodable(mixed $body): void
    {
        /** @Given a body carrying a number JSON cannot represent */
        /** @Then an exception telling so is raised */
        $this->expectException(ResponseBodyIsNotEncodable::class);
        $this->expectExceptionMessage('Response body cannot be encoded as JSON: Inf and NaN cannot be JSON encoded.');

        /** @When a response is created with it */
        Response::ok(body: $body);
    }

    #[DataProvider('reasonPhrasesWithControlCharacters')]
    public function testWithStatusWhenThePhraseHasControlCharactersThenBecomesOneLine(
        string $phrase,
        string $expected
    ): void {
        /** @Given a reason phrase taken from a message with several lines */

        /** @When it is given with a status */
        $response = Response::badRequest(body: null)->withStatus(400, $phrase);

        /** @Then the status line is still one line */
        self::assertSame($expected, $response->getReasonPhrase());
    }

    public function testWithStatusWhenCustomReasonPhraseGivenThenReasonPhraseIsHonored(): void
    {
        /** @Given an HTTP response */
        $response = Response::ok(body: null);

        /** @When calling withStatus with a custom reason phrase */
        $updated = $response->withStatus(Code::OK->value, 'All Good');

        /** @Then the custom reason phrase is returned */
        self::assertSame('All Good', $updated->getReasonPhrase());
    }

    public function testOkWhenAnArrayRefersToItselfThenThrowsResponseBodyIsNotEncodable(): void
    {
        /** @Given an array */
        $body = ['color' => Color::RED];

        /** @And it refers to itself */
        $body['self'] = &$body;

        /** @Then an exception telling the body cannot be encoded is raised */
        $this->expectException(ResponseBodyIsNotEncodable::class);

        /** @When creating a response with it */
        Response::ok(body: $body);
    }

    public function testServiceUnavailableWhenBodyGivenThenReturnsResponseWithStatus503(): void
    {
        /** @Given a body with service downtime details */
        $body = ['error' => 'Service Unavailable', 'message' => 'The service is temporarily unavailable.'];

        /** @When the response is created with the body */
        $actual = Response::serviceUnavailable(body: $body);

        /** @Then the status is 503 */
        self::assertSame(Code::SERVICE_UNAVAILABLE->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testWithStatusWhenEmptyReasonPhraseGivenThenEnumDerivedPhraseIsUsed(): void
    {
        /** @Given an HTTP response */
        $response = Response::ok(body: null);

        /** @When calling withStatus with an empty reason phrase */
        $updated = $response->withStatus(Code::OK->value);

        /** @Then the enum-derived phrase is returned */
        self::assertSame(Code::OK->message(), $updated->getReasonPhrase());
    }

    public function testGetBodyWhenSeekedToOffsetThenSubsequentReadsResumeFromThatOffset(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When seeking past the opening brace */
        $stream->seek(1);

        /** @Then the next read starts at the requested offset */
        self::assertSame('"', $stream->read(1));
    }

    public function testInternalServerErrorWhenBodyGivenThenReturnsResponseWithStatus500(): void
    {
        /** @Given a body with error details */
        $body = ['code' => 10000, 'message' => 'An unexpected error occurred on the server.'];

        /** @When the response is created with the body */
        $actual = Response::internalServerError(body: $body);

        /** @Then the status is 500 */
        self::assertSame(Code::INTERNAL_SERVER_ERROR->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testOkWhenAnObjectRefersToItselfThenThrowsResponseBodyIsNotEncodable(): void
    {
        /** @Given a parent */
        $parent = (object)['color' => Color::RED];

        /** @And two children that refer to it */
        $parent->children = [(object)['parent' => $parent], (object)['parent' => $parent]];

        /** @Then an exception telling the body cannot be encoded is raised */
        $this->expectException(ResponseBodyIsNotEncodable::class);

        /** @When creating a response with the parent */
        Response::ok(body: ['parent' => $parent]);
    }

    public function testUnprocessableEntityWhenBodyGivenThenReturnsResponseWithStatus422(): void
    {
        /** @Given a body with validation errors */
        $body = ['error' => 'Validation Failed', 'message' => 'The input data did not pass validation.'];

        /** @When the response is created with the body */
        $actual = Response::unprocessableEntity(body: $body);

        /** @Then the status is 422 */
        self::assertSame(Code::UNPROCESSABLE_ENTITY->value, $actual->getStatusCode());
        self::assertTrue(Code::isErrorCode(code: $actual->getStatusCode()));
    }

    public function testWithStatusWhenCustomPhraseSetThenSubsequentWithHeaderPreservesIt(): void
    {
        /** @Given an HTTP response with a custom reason phrase */
        $response = Response::ok(body: null)->withStatus(Code::OK->value, 'All Good');

        /** @When adding a header to that response */
        $updated = $response->withHeader('X-Trace-Id', 'abc');

        /** @Then the custom reason phrase is still returned */
        self::assertSame('All Good', $updated->getReasonPhrase());
    }

    public function testGetBodyWhenStreamWrittenAdditionalDataThenContentsGrowAccordingly(): void
    {
        /** @Given a response stream positioned at end-of-file */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();
        $stream->seek(0, SEEK_END);

        /** @When appending one byte via the StreamInterface write() */
        $stream->write('+');

        /** @Then the stream size grows accordingly */
        self::assertSame(strlen('{"name":"Hydra"}+'), $stream->getSize());
    }

    public function testFromWhenBodyCarriesAccentsAndSlashesThenTheyAreWrittenAsThemselves(): void
    {
        /** @Given a body carrying accented text and a path */
        $body = ['message' => 'O serviço está indisponível.', 'link' => '/v1/orders'];

        /** @When a response is built from it */
        $response = Response::from(body: $body, code: Code::SERVICE_UNAVAILABLE);

        /** @Then the payload reads as it was written, with nothing escaped */
        self::assertSame(
            '{"message":"O serviço está indisponível.","link":"/v1/orders"}',
            (string)$response->getBody()
        );
    }

    public function testOkWhenAnArrayRefersToItselfTwiceThenThrowsResponseBodyIsNotEncodable(): void
    {
        /** @Given an array */
        $body = [];

        /** @And it refers to itself */
        $body['parent'] = &$body;

        /** @And it does so a second time */
        $body['child'] = &$body;

        /** @Then an exception telling the body refers to itself is raised */
        $this->expectException(ResponseBodyIsNotEncodable::class);
        $this->expectExceptionMessage('Response body cannot be encoded as JSON: Recursion detected.');

        /** @When creating a response with it */
        Response::ok(body: $body);
    }

    public function testGetBodyWhenContentsReadThenReturnsTheWrittenJsonWithoutRequiringRewind(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When reading the stream contents directly */
        $contents = $stream->getContents();

        /** @Then the contents match the encoded body without needing a manual rewind */
        self::assertSame('{"name":"Hydra"}', $contents);
    }

    public function testGetBodyWhenMetadataRequestedForModeKeyThenExposesUnderlyingResourceMode(): void
    {
        /** @Given a response with a body */
        $stream = Response::ok(body: ['name' => 'Hydra'])->getBody();

        /** @When asking for the stream mode key */
        $mode = $stream->getMetadata('mode');

        /** @Then the value reflects the in-memory resource mode */
        self::assertSame('w+b', $mode);
    }

    public static function writes(): array
    {
        return [
            'at the start'         => [0, 'Ch', 'Chdra', 2],
            'over the end'         => [4, 'ogen', 'Hydrogen', 8],
            'at the end'           => [5, '+', 'Hydra+', 6],
            'past the end'         => [7, '+', "Hydra\0\0+", 8],
            'nothing at the start' => [0, '', 'Hydra', 0],
            'nothing past the end' => [7, '', 'Hydra', 7]
        ];
    }

    public static function resources(): array
    {
        $closed = fopen('php://memory', 'rb');
        fclose($closed);

        return [
            'an open file'  => [fopen('php://memory', 'rb'), 'body type <resource (stream)> is not supported'],
            'a closed file' => [$closed, 'body type <resource (closed)> is not supported']
        ];
    }

    public static function refusedSeeks(): array
    {
        return [
            'before the start'               => [-1, SEEK_SET, 'Stream is not seekable to offset -1 with whence 0.'],
            'before the start, from inside'  => [
                -5,
                SEEK_CUR,
                'Stream is not seekable to offset -5 with whence 1.'
            ],
            'before the start, from the end' => [-11, SEEK_END, 'Stream is not seekable to offset -11 with whence 2.'],
            'beyond the largest position'    => [
                (PHP_INT_MAX - 3),
                SEEK_CUR,
                'Stream is not seekable to offset 9223372036854775804 with whence 1.'
            ],
            'an unknown whence'              => [0, 9, 'Stream is not seekable to offset 0 with whence 9.']
        ];
    }

    public static function acceptedSeeks(): array
    {
        return [
            'the start'                   => [0, SEEK_SET, 0],
            'forward from the position'   => [2, SEEK_CUR, 6],
            'back to the start'           => [-4, SEEK_CUR, 0],
            'back from the end'           => [-10, SEEK_END, 0],
            'past the end'                => [2, SEEK_END, 12],
            'the largest position'        => [PHP_INT_MAX, SEEK_SET, PHP_INT_MAX],
            'the largest from the middle' => [(PHP_INT_MAX - 4), SEEK_CUR, PHP_INT_MAX]
        ];
    }

    public static function acceptedStatuses(): array
    {
        return [
            'lowest of the range'    => [100, 'Continue'],
            'highest of the range'   => [599, ''],
            'success without a case' => [299, '']
        ];
    }

    public static function bodyProviderData(): array
    {
        return [
            'UnitEnum'            => [
                'body'     => Color::RED,
                'expected' => 'RED'
            ],
            'BackedEnum'          => [
                'body'     => Status::PAID,
                'expected' => '1'
            ],
            'Null value'          => [
                'body'     => null,
                'expected' => ''
            ],
            'Empty string'        => [
                'body'     => '',
                'expected' => ''
            ],
            'Non-empty string'    => [
                'body'     => 'Hello, World!',
                'expected' => 'Hello, World!'
            ],
            'Serializer object'   => [
                'body'     => new Order(
                    id: 1,
                    products: new Products(elements: [
                        new Product(name: 'Product One', amount: new Amount(value: 100.50, currency: Currency::USD)),
                        new Product(name: 'Product Two', amount: new Amount(value: 200.75, currency: Currency::BRL))
                    ])
                ),
                'expected' => json_encode([
                    'id'       => 1,
                    'products' => [
                        ['name' => 'Product One', 'amount' => ['value' => 100.50, 'currency' => 'USD']],
                        ['name' => 'Product Two', 'amount' => ['value' => 200.75, 'currency' => 'BRL']]
                    ]
                ], (JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))
            ],
            'Boolean true value'  => [
                'body'     => true,
                'expected' => 'true'
            ],
            'Boolean false value' => [
                'body'     => false,
                'expected' => 'false'
            ],
            'Large integer value' => [
                'body'     => PHP_INT_MAX,
                'expected' => (string)PHP_INT_MAX
            ]
        ];
    }

    public static function arraysWithObjects(): array
    {
        $fee = new Fee(cents: 5);

        return [
            'a value with private state'             => [['fee' => $fee], '{"fee":{"cents":5}}'],
            'a value beside an address'              => [
                ['url' => 'https://a.b', 'fee' => $fee],
                '{"url":"https://a.b","fee":{"cents":5}}'
            ],
            'the same value twice'                   => [[$fee, $fee], '[{"cents":5},{"cents":5}]'],
            'a list of values'                       => [
                ['products' => new Products(elements: [
                    new Product(name: 'Tea', amount: new Amount(value: 1.0, currency: Currency::USD))
                ])],
                '{"products":[{"name":"Tea","amount":{"value":1.0,"currency":"USD"}}]}'
            ],
            'an empty list of values'                => [['products' => new Products()], '{"products":[]}'],
            'a list inside an object'                => [
                ['order' => new Order(id: 1, products: new Products())],
                '{"order":{"id":1,"products":[]}}'
            ],
            'values inside a plain object'           => [
                ['fees' => (object)[$fee, 'none']],
                '{"fees":{"0":{"cents":5},"1":"none"}}'
            ],
            'an enum without values'                 => [['color' => Color::RED], '{"color":"RED"}'],
            'an enum with values'                    => [
                ['color' => Color::RED, 'status' => Status::PAID],
                '{"color":"RED","status":1}'
            ],
            'a declared form carrying a value'       => [
                ['charge' => new Charge(details: ['fee' => $fee, 'color' => Color::RED])],
                '{"charge":{"fee":{"cents":5},"color":"RED"}}'
            ],
            'a declared form with visible state'     => [
                ['receipt' => new Receipt(code: 'A1')],
                '{"receipt":{"receipt":{"cents":5}}}'
            ],
            'a collection with a declared form'      => [
                ['fees' => Fees::createFrom(elements: [$fee, $fee])],
                '{"fees":{"count":2,"last":{"cents":5}}}'
            ],
            'a declared form that is null'           => [
                ['charge' => new Charge(details: null), 'fee' => $fee],
                '{"charge":null,"fee":{"cents":5}}'
            ],
            'an empty object'                        => [['meta' => new stdClass()], '{"meta":{}}'],
            'an object that only declares a text'    => [
                ['reference' => new Reference(code: 'A1')],
                '{"reference":{}}'
            ],
            'a value that fails to give its form'    => [
                [
                    'fee'   => $fee,
                    'draft' => new Draft(fields: static fn(): array => throw new LogicException('Not ready.'))
                ],
                '{"fee":{"cents":5},"draft":{}}'
            ],
            'a value that JSON cannot represent'     => [
                ['draft' => new Draft(fields: static fn(): array => ['ratio' => NAN])],
                '{"draft":{}}'
            ],
            'a text that looks like an empty object' => [['text' => '{}'], '{"text":"{}"}'],
            'an object with visible state'           => [
                ['dragon' => new Dragon(name: 'Hydra', weight: 1.5), 'fee' => $fee],
                '{"dragon":{"name":"Hydra","weight":1.5},"fee":{"cents":5}}'
            ]
        ];
    }

    public static function invalidTextBodies(): array
    {
        return [
            'an array'  => [['name' => "Jos\xE9", 'age' => 3], '{"name":"Jos�","age":3}'],
            'an object' => [
                new Product(name: "Jos\xE9", amount: new Amount(value: 1.0, currency: Currency::USD)),
                '{"name":"Jos�","amount":{"value":1.0,"currency":"USD"}}'
            ]
        ];
    }

    public static function unencodableBodies(): array
    {
        return [
            'a number'               => [NAN],
            'an array'               => [['ratio' => INF]],
            'an object with a float' => [new Product(
                name: 'Product One',
                amount: new Amount(value: NAN, currency: Currency::USD)
            )]
        ];
    }

    public static function statusesOutOfRange(): array
    {
        return [
            'below the range' => [99],
            'above the range' => [600]
        ];
    }

    public static function jsonDeclaringBodies(): array
    {
        return [
            'an array'       => [new Charge(details: ['id' => 1]), '{"id":1}'],
            'a text'         => [new Charge(details: 'paid'), '"paid"'],
            'a value inside' => [new Charge(details: ['fee' => new Fee(cents: 5)]), '{"fee":{"cents":5}}'],
            'an instant'     => [
                Instant::fromString(value: '2026-12-09T12:00:00+00:00'),
                '"2026-12-09T12:00:00+00:00"'
            ]
        ];
    }

    public static function responseFromProvider(): array
    {
        return [
            'I am a teapot'                           => [
                'code'         => Code::IM_A_TEAPOT,
                'body'         => 'Short and stout',
                'expectedBody' => 'Short and stout'
            ],
            'OK with array body'                      => [
                'code'         => Code::OK,
                'body'         => ['status' => 'success'],
                'expectedBody' => '{"status":"success"}'
            ],
            'Accepted with null body'                 => [
                'code'         => Code::ACCEPTED,
                'body'         => null,
                'expectedBody' => ''
            ],
            'Not Found with string body'              => [
                'code'         => Code::NOT_FOUND,
                'body'         => 'Resource not found',
                'expectedBody' => 'Resource not found'
            ],
            'Internal Server Error with complex body' => [
                'code'         => Code::INTERNAL_SERVER_ERROR,
                'body'         => ['error' => ['code' => 500, 'message' => 'Crash']],
                'expectedBody' => '{"error":{"code":500,"message":"Crash"}}'
            ]
        ];
    }

    public static function statusesWithoutContent(): array
    {
        return [
            '100 Continue'      => [Code::CONTINUE],
            '103 Early Hints'   => [Code::EARLY_HINTS],
            '204 No Content'    => [Code::NO_CONTENT],
            '205 Reset Content' => [Code::RESET_CONTENT],
            '304 Not Modified'  => [Code::NOT_MODIFIED]
        ];
    }

    public static function readingsOfAClosedStream(): array
    {
        return [
            'read'  => [static fn(StreamInterface $stream): string => $stream->read(1)],
            'tell'  => [static fn(StreamInterface $stream): int => $stream->tell()],
            'seek'  => [static fn(StreamInterface $stream) => $stream->seek(0)],
            'write' => [static fn(StreamInterface $stream): int => $stream->write('abc')]
        ];
    }

    public static function reasonPhrasesWithControlCharacters(): array
    {
        return [
            'line feed'               => ["Amount is wrong\nexpected a decimal", 'Amount is wrong expected a decimal'],
            'carriage return'         => ["OK\rX", 'OK X'],
            'line break and header'   => ["OK\r\nX-Injected: 1", 'OK X-Injected: 1'],
            'null, escape and delete' => ["OK\x00\x1B\x7FX", 'OK X'],
            'tab and accents'         => ["Já\texiste", "Já\texiste"]
        ];
    }
}
