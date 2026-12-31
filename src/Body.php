<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Exceptions\RequestBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Exceptions\ResponseStreamIsClosed;
use TinyBlocks\Http\Internal\JsonPayload;
use TinyBlocks\Http\Internal\Server\Request\RequestPayload;
use TinyBlocks\Http\Internal\Stream\StreamContent;

/**
 * Decoded payload of an HTTP message, represented as an associative array.
 *
 * Supports construction from raw arrays, PSR-7 server requests, and PSR-7 responses.
 * Individual entries are accessed as typed {@see Attribute} wrappers.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Messages
 */
final readonly class Body
{
    private function __construct(private array $data)
    {
    }

    /**
     * Creates a Body from an array of decoded data.
     *
     * @param array<int|string, mixed> $data The decoded body data, by field name or, in a JSON list, by position.
     * @return Body A Body wrapping the supplied data.
     */
    public static function fromArray(array $data): Body
    {
        return new Body(data: $data);
    }

    /**
     * Creates a Body from a PSR-7 response, decoding the JSON payload and degrading to empty on failure.
     *
     * <p>The body is materialized into a PHP string, so a byte ceiling bounds how much of the
     * response is read. Crossing the ceiling raises {@see ResponseBodyTooLarge}, and the payload
     * is never decoded. The ceiling defaults to 16 MiB when no value is supplied.</p>
     *
     * @param ResponseInterface $response The PSR-7 response whose body is decoded.
     * @param int|null $maxBytes The byte ceiling applied to the response body, or null for the 16 MiB default.
     * @return Body A Body carrying the decoded payload, or an empty Body when decoding fails.
     * @throws ResponseBodyTooLarge If the response body exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the stream of the response is closed or detached.
     * @throws ResponseBodyIsIncomplete If the connection fails while the body is read.
     */
    public static function fromResponse(ResponseInterface $response, ?int $maxBytes = null): Body
    {
        $content = StreamContent::of(stream: $response->getBody())->upTo(maxBytes: $maxBytes);

        return new Body(data: JsonPayload::from(content: $content)->toArray());
    }

    /**
     * Creates a Body from a PSR-7 server request, decoding a JSON or a form payload.
     *
     * <p>The raw body is decoded as JSON up to 64 levels deep. When it is empty, the parsed body of the request is
     * used instead. A decoding failure gives an empty Body rather than an exception. An integer above
     * <code>PHP_INT_MAX</code> is kept as a string with every digit.</p>
     *
     * <p>A body declared as <code>application/x-www-form-urlencoded</code> or <code>multipart/form-data</code>, and
     * that is not a JSON object or array, gives the fields the PSR-7 request already parsed. When it parsed none, a
     * URL-encoded body is decoded from its raw content, and a multipart one gives an empty Body.</p>
     *
     * @param ServerRequestInterface $request The incoming PSR-7 server request.
     * @return Body A Body carrying the decoded payload, or an empty Body when decoding fails or
     *              the payload is not an array.
     * @throws RequestBodyIsIncomplete If the stream of the request fails or is closed.
     */
    public static function fromServerRequest(ServerRequestInterface $request): Body
    {
        return new Body(data: RequestPayload::from(request: $request)->toArray());
    }

    /**
     * Returns the Attribute associated with the given key.
     *
     * @param string $key The key to look up in the body.
     * @return Attribute The Attribute wrapping the value, or wrapping <code>null</code> when absent.
     */
    public function get(string $key): Attribute
    {
        $attributeValue = ($this->data[$key] ?? null);

        return Attribute::from(value: $attributeValue);
    }

    /**
     * Returns the Body as an associative array.
     *
     * @return array<string, mixed> The decoded body data.
     */
    public function toArray(): array
    {
        return $this->data;
    }
}
