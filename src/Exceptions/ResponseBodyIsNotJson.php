<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use JsonException;
use RuntimeException;

/**
 * Raised when a response body read through <code>bodyOrFail()</code> is not a JSON object or array.
 *
 * <p>An HTML error page, a truncated document, a document that starts with a byte order mark, one nested more than
 * 64 levels deep, and a single value such as <code>42</code> are all refused. The message never carries the body.</p>
 */
final class ResponseBodyIsNotJson extends RuntimeException implements HttpException
{
    private const string REASON = 'Response body is not a JSON object or array.';

    private function __construct(?JsonException $previous)
    {
        parent::__construct(message: ResponseBodyIsNotJson::REASON, previous: $previous);
    }

    /**
     * Creates a ResponseBodyIsNotJson from the failure of the JSON decoder, if any.
     *
     * @param JsonException|null $exception The failure of the decoder, kept as the previous throwable, or null when
     *                                      the body is valid JSON that is neither an object nor an array.
     * @return ResponseBodyIsNotJson The composed exception describing the refused body.
     */
    public static function from(?JsonException $exception): ResponseBodyIsNotJson
    {
        return new ResponseBodyIsNotJson(previous: $exception);
    }
}
