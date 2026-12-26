<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use JsonException;
use RuntimeException;

/**
 * Raised when the body of a response cannot be encoded as JSON, such as one carrying INF or NAN.
 *
 * <p>A server response encodes its body when it is created. A synthesized client response encodes it only when its
 * raw content or its stream is asked for, and the decoded body stays readable through <code>body()</code>.</p>
 */
final class ResponseBodyIsNotEncodable extends RuntimeException implements HttpException
{
    private const string REASON_TEMPLATE = 'Response body cannot be encoded as JSON: %s.';

    private function __construct(JsonException $previous)
    {
        $template = ResponseBodyIsNotEncodable::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $previous->getMessage()), previous: $previous);
    }

    /**
     * Creates a ResponseBodyIsNotEncodable from the failure of the JSON encoder.
     *
     * @param JsonException $exception The failure raised by the JSON encoder, kept as the previous throwable.
     * @return ResponseBodyIsNotEncodable The composed exception describing the body that cannot be encoded.
     */
    public static function from(JsonException $exception): ResponseBodyIsNotEncodable
    {
        return new ResponseBodyIsNotEncodable(previous: $exception);
    }
}
