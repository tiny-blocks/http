<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use JsonException;
use RuntimeException;

/**
 * Raised when a request body read through <code>bodyOrFail()</code> is neither a form nor a JSON object or array.
 *
 * <p>A truncated document, one that starts with a byte order mark, one nested more than 64 levels deep, and a single
 * value such as <code>42</code> are all refused. The message never carries the body.</p>
 */
final class RequestBodyIsNotJson extends RuntimeException implements HttpException
{
    private const string REASON = 'Request body is not a JSON object or array.';

    private function __construct(?JsonException $previous)
    {
        parent::__construct(message: RequestBodyIsNotJson::REASON, previous: $previous);
    }

    /**
     * Creates a RequestBodyIsNotJson from the failure of the JSON decoder, if any.
     *
     * @param JsonException|null $exception The failure of the decoder, kept as the previous throwable, or null when
     *                                      the body is valid JSON that is neither an object nor an array.
     * @return RequestBodyIsNotJson The composed exception describing the refused body.
     */
    public static function from(?JsonException $exception): RequestBodyIsNotJson
    {
        return new RequestBodyIsNotJson(previous: $exception);
    }
}
