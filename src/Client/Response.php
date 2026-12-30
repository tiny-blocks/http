<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpResponseUnsuccessful;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotJson;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Exceptions\ResponseStreamIsClosed;
use TinyBlocks\Http\Exceptions\ResponseStreamIsConsumed;
use TinyBlocks\Http\Exceptions\StatusCodeIsUnnamed;
use TinyBlocks\Http\Exceptions\SynthesizedResponseHasNoRaw;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\Client\BufferedContent;
use TinyBlocks\Http\Internal\Client\DecodedContent;
use TinyBlocks\Http\Internal\Client\ResponseContent;
use TinyBlocks\Http\Internal\Client\StatusCode;
use TinyBlocks\Http\Internal\Client\StreamedContent;

/**
 * Typed wrapper around an HTTP response carrying a status code, body, and headers.
 *
 * <p>Can be constructed from a PSR-7 response or synthesized directly from a status code and
 * an optional body for use in tests and in-memory transports. A buffered response reads its
 * body when it is built. A streamed response reads nothing until the body is asked for.</p>
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Messages
 */
final readonly class Response
{
    private function __construct(
        private ?ResponseInterface $psr,
        private int $status,
        private ResponseContent $content,
        private Headers $headers
    ) {
    }

    /**
     * Creates a Response from a PSR-7 response, reading its body at once.
     *
     * <p>The byte ceiling bounds how much of the PSR-7 body is read. Crossing it closes the body and
     * raises {@see ResponseBodyTooLarge}. The ceiling defaults to 16 MiB. The body is decoded as JSON
     * the first time {@see Response::body()} is called, and the decoded Body is kept. Any status is
     * accepted, including one the {@see Code} enum does not name.</p>
     *
     * @param ResponseInterface $response The underlying PSR-7 response.
     * @param int|null $maxBytes The byte ceiling applied to the response body, or null for the 16 MiB default.
     * @return Response A wrapped Response carrying the PSR-7 message.
     * @throws ResponseBodyTooLarge If the response body exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the stream of the response is closed or detached.
     * @throws ResponseBodyIsIncomplete If the connection fails while the body is read.
     */
    public static function from(ResponseInterface $response, ?int $maxBytes = null): Response
    {
        return new Response(
            psr: $response,
            status: $response->getStatusCode(),
            content: BufferedContent::fromStream(stream: $response->getBody(), maxBytes: $maxBytes),
            headers: Headers::fromMessage(message: $response)
        );
    }

    /**
     * Synthesizes a response from a status code and an optional body and headers.
     *
     * <p>The raw content of the synthesized response is the body encoded as JSON, or an empty
     * string when no body is given.</p>
     *
     * @param Code $code The HTTP status code carried by the synthesized response.
     * @param array<string, mixed>|null $body The response body as an associative array, or null for an empty body.
     * @param Headers|null $headers The response headers, or null for an empty headers instance.
     * @return Response A synthesized response without a backing PSR-7 message.
     */
    public static function with(Code $code, ?array $body = null, ?Headers $headers = null): Response
    {
        return new Response(
            psr: null,
            status: $code->value,
            content: DecodedContent::from(body: $body),
            headers: ($headers ?? Headers::empty())
        );
    }

    /**
     * Creates a Response from a PSR-7 response without reading its body.
     *
     * <p>Nothing is read or decoded until {@see Response::body()}, {@see Response::content()} or
     * the stream returned by {@see Response::stream()} is read, so a body of any size can be
     * consumed piece by piece. <code>body()</code> and <code>content()</code> read the whole body under
     * the byte ceiling, from the start when the stream is seekable, then close the stream and keep the
     * content for later calls.</p>
     *
     * @param ResponseInterface $response The underlying PSR-7 response.
     * @param int|null $maxBytes The byte ceiling applied when body() or content() reads the stream, or null
     *                           for the 16 MiB default.
     * @return Response A wrapped Response whose body is still unread.
     */
    public static function streamed(ResponseInterface $response, ?int $maxBytes = null): Response
    {
        return new Response(
            psr: $response,
            status: $response->getStatusCode(),
            content: StreamedContent::from(stream: $response->getBody(), maxBytes: $maxBytes),
            headers: Headers::fromMessage(message: $response)
        );
    }

    /**
     * Synthesizes a response from a status code and a raw payload, such as CSV or plain text.
     *
     * <p>The payload is decoded as JSON only for {@see Response::body()}, and it is readable as is
     * through {@see Response::content()} and {@see Response::stream()}.</p>
     *
     * @param Code $code The HTTP status code carried by the synthesized response.
     * @param string $content The raw payload of the response.
     * @param Headers|null $headers The response headers, or null for an empty headers instance.
     * @return Response A synthesized response without a backing PSR-7 message.
     */
    public static function withContent(Code $code, string $content, ?Headers $headers = null): Response
    {
        return new Response(
            psr: null,
            status: $code->value,
            content: BufferedContent::fromContent(content: $content),
            headers: ($headers ?? Headers::empty())
        );
    }

    /**
     * Returns the underlying PSR-7 response.
     *
     * @return ResponseInterface The original PSR-7 response wrapped by this instance.
     * @throws SynthesizedResponseHasNoRaw If the response was synthesized via {@see Response::with()} or
     *                                      {@see Response::withContent()} and has no backing PSR-7 message.
     */
    public function raw(): ResponseInterface
    {
        if (is_null($this->psr)) {
            throw SynthesizedResponseHasNoRaw::create();
        }

        return $this->psr;
    }

    /**
     * Returns the body.
     *
     * <p>The reading is lenient: a body that is not a JSON object or array, such as an HTML error page or a truncated
     * document, gives an empty Body, and its text stays readable through {@see Response::content()}. Use
     * {@see Response::bodyOrFail()} to have it refused. An integer outside the native range is read as text, with
     * all of its digits.</p>
     *
     * <p>On a streamed response, the first read of the body consumes the stream under the byte ceiling
     * and closes it. The content read is kept, so this method and content() can be called again.</p>
     *
     * @return Body The parsed body of the response.
     * @throws ResponseBodyTooLarge If the response is streamed and its body exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the response is streamed and its stream was closed before the body
     *                                was read whole, by close() or by a first read that failed.
     * @throws ResponseBodyIsIncomplete If the response is streamed and the connection fails while its body is read.
     */
    public function body(): Body
    {
        return $this->content->body();
    }

    /**
     * Returns the status code.
     *
     * @return Code The status code carried by the response.
     * @throws StatusCodeIsUnnamed If the status has no named Code case. Decide with recognizedCode(),
     *                             which never raises, and log statusCode().
     */
    public function code(): Code
    {
        return StatusCode::from(value: $this->status)->code();
    }

    /**
     * Closes the body stream of the response, which ends the connection or file it reads from.
     *
     * <p>Safe to call more than once. A synthesized response has nothing to close. A resource detached
     * from the stream is no longer reached and is closed by whoever detached it. On a streamed response
     * whose body was not read whole, any later read of the body raises {@see ResponseStreamIsClosed}.</p>
     */
    public function close(): void
    {
        $this->content->close();
    }

    /**
     * Returns this response when its status is in the 2xx range, otherwise throws.
     *
     * <p>Opt-in, explicit alternative to checking {@see Response::isSuccess()} at the call site. A 4xx or
     * 5xx is a well-formed response, not a transport failure, so the {@see Transport} contract still
     * returns it. The thrown {@see HttpResponseUnsuccessful} carries the status and {@see Body}.</p>
     *
     * @return Response This response, when the status is successful.
     * @throws HttpResponseUnsuccessful When the status is not in the 2xx range.
     * @throws ResponseBodyTooLarge If the status is not in the 2xx range, the response is streamed, and its
     *                              body exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the status is not in the 2xx range, the response is streamed, and its
     *                                stream was closed before its body was read whole.
     * @throws ResponseBodyIsIncomplete If the status is not in the 2xx range, the response is streamed, and the
     *                                  connection fails while its body is read.
     */
    public function orFail(): Response
    {
        if ($this->isSuccess()) {
            return $this;
        }

        throw HttpResponseUnsuccessful::fromStatusCode(body: $this->body(), statusCode: $this->status);
    }

    /**
     * Returns the body as a stream.
     *
     * <p>On a streamed response, this is the live PSR-7 stream: read it piece by piece and close the
     * response when done. A detached resource is no longer closed by close() and is the caller's to
     * close. On a buffered or synthesized response, this is a fresh stream over the content.</p>
     *
     * <p>A failure while the live stream is read is the one that PSR-7 stream raises, a <code>RuntimeException</code>
     * that is not an <code>HttpException</code>.</p>
     *
     * @return StreamInterface The stream the body is read from.
     * @throws ResponseStreamIsConsumed If the response is streamed and body() or content() already read it whole.
     * @throws ResponseStreamIsClosed If the response is streamed and was closed before its body was read whole.
     * @throws ResponseBodyIsNotEncodable If the response was synthesized from a body that cannot be encoded as JSON.
     */
    public function stream(): StreamInterface
    {
        return $this->content->stream();
    }

    /**
     * Returns the body as raw text, without decoding it.
     *
     * <p>Reads bodies that are not JSON, such as CSV or plain text. On a streamed response, the first
     * read consumes the stream under the byte ceiling and closes it. The content read is kept, so this
     * method and body() can be called again.</p>
     *
     * @return string The raw body of the response.
     * @throws ResponseBodyTooLarge If the response is streamed and its body exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the response is streamed and its stream was closed before the body
     *                                was read whole, by close() or by a first read that failed.
     * @throws ResponseBodyIsIncomplete If the response is streamed and the connection fails while its body is read.
     * @throws ResponseBodyIsNotEncodable If the response was synthesized from a body that cannot be encoded as JSON.
     */
    public function content(): string
    {
        return $this->content->content();
    }

    /**
     * Returns the headers.
     *
     * @return Headers The headers carried by the response.
     */
    public function headers(): Headers
    {
        return $this->headers;
    }

    /**
     * Tells whether the status code denotes an error response.
     *
     * @return bool True when the status falls in 400 to 599, named by the Code enum or not, otherwise false.
     */
    public function isError(): bool
    {
        return Code::isErrorCode(code: $this->status);
    }

    /**
     * Tells whether the status code denotes a successful response.
     *
     * @return bool True when the status falls in the 2xx range, named by the Code enum or not, otherwise false.
     */
    public function isSuccess(): bool
    {
        return Code::isSuccessCode(code: $this->status);
    }

    /**
     * Returns the body, refusing one that is not a JSON object or array.
     *
     * <p>The strict counterpart of {@see Response::body()}, for a caller that must not take a proxy error page served
     * as a success for an empty payload. An empty body, such as the one of a 204, gives an empty Body.</p>
     *
     * @return Body The parsed body of the response.
     * @throws ResponseBodyTooLarge If the response is streamed and its body exceeds the byte ceiling.
     * @throws ResponseBodyIsNotJson If the body is neither empty nor a JSON object or array.
     * @throws ResponseStreamIsClosed If the response is streamed and its stream was closed before the body
     *                                was read whole, by close() or by a first read that failed.
     * @throws ResponseBodyIsIncomplete If the response is streamed and the connection fails while its body is read.
     */
    public function bodyOrFail(): Body
    {
        return $this->content->bodyOrFail();
    }

    /**
     * Returns the status code as an integer.
     *
     * @return int The status carried by the response, including one the Code enum does not name.
     */
    public function statusCode(): int
    {
        return $this->status;
    }

    /**
     * Returns the status as the Code to decide with, which every status has.
     *
     * <p>A status without a named Code case gives the code of its class, as RFC 9110 asks of a client: a 460 gives
     * <code>BAD_REQUEST</code>, and a 522 gives <code>INTERNAL_SERVER_ERROR</code>. A status outside 100 to 599 gives
     * <code>INTERNAL_SERVER_ERROR</code>. The value of the code is then not the status received, which
     * <code>statusCode()</code> returns.</p>
     *
     * @return Code The named code of the status, or the one of its class.
     * @see https://www.rfc-editor.org/rfc/rfc9110#section-15
     */
    public function recognizedCode(): Code
    {
        return StatusCode::from(value: $this->status)->recognizedCode();
    }
}
