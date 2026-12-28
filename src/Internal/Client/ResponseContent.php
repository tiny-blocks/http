<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotJson;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Exceptions\ResponseStreamIsClosed;
use TinyBlocks\Http\Exceptions\ResponseStreamIsConsumed;

/**
 * Payload of a client response, readable as decoded JSON, as raw text, or as a stream.
 */
interface ResponseContent
{
    /**
     * Returns the payload decoded as JSON.
     *
     * @return Body The decoded payload, or an empty Body when the payload is not a JSON object or array.
     * @throws ResponseBodyTooLarge If the payload has to be read and exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the payload has to be read and its stream was closed unread.
     * @throws ResponseBodyIsIncomplete If the payload has to be read and its stream fails before the end.
     */
    public function body(): Body;

    /**
     * Closes the stream the payload is read from, if any. A payload already read stays readable.
     */
    public function close(): void;

    /**
     * Returns the payload as a stream.
     *
     * @return StreamInterface The stream the payload is read from.
     * @throws ResponseStreamIsConsumed If the payload was already read whole from its stream.
     * @throws ResponseStreamIsClosed If the stream was closed before the payload was read whole.
     * @throws ResponseBodyIsNotEncodable If the payload is a synthesized body that cannot be encoded as JSON.
     */
    public function stream(): StreamInterface;

    /**
     * Returns the payload as raw text, without decoding it.
     *
     * @return string The raw payload.
     * @throws ResponseBodyTooLarge If the payload has to be read and exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the payload has to be read and its stream was closed unread.
     * @throws ResponseBodyIsIncomplete If the payload has to be read and its stream fails before the end.
     * @throws ResponseBodyIsNotEncodable If the payload is a synthesized body that cannot be encoded as JSON.
     */
    public function content(): string;

    /**
     * Returns the payload decoded as JSON, refusing one that is not a JSON object or array.
     *
     * @return Body The decoded payload, or an empty Body when the payload is empty.
     * @throws ResponseBodyTooLarge If the payload has to be read and exceeds the byte ceiling.
     * @throws ResponseBodyIsNotJson If the payload is neither empty nor a JSON object or array.
     * @throws ResponseStreamIsClosed If the payload has to be read and its stream was closed unread.
     * @throws ResponseBodyIsIncomplete If the payload has to be read and its stream fails before the end.
     */
    public function bodyOrFail(): Body;
}
