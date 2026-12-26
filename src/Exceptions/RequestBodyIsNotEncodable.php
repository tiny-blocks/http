<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use JsonException;

/**
 * Raised when the body of an outbound request cannot be encoded as JSON, such as one carrying INF or NAN.
 *
 * <p>A <code>JsonException</code> too, carrying the code and the text of the failure of the encoder.</p>
 */
final class RequestBodyIsNotEncodable extends JsonException implements HttpException
{
    private const string REASON_TEMPLATE = 'Request body cannot be encoded as JSON: %s.';

    private function __construct(JsonException $previous)
    {
        $template = RequestBodyIsNotEncodable::REASON_TEMPLATE;

        parent::__construct(
            message: sprintf($template, $previous->getMessage()),
            code: $previous->getCode(),
            previous: $previous
        );
    }

    /**
     * Creates a RequestBodyIsNotEncodable from the failure of the JSON encoder.
     *
     * @param JsonException $exception The failure raised by the JSON encoder, kept as the previous throwable.
     * @return RequestBodyIsNotEncodable The composed exception describing the body that cannot be encoded.
     */
    public static function from(JsonException $exception): RequestBodyIsNotEncodable
    {
        return new RequestBodyIsNotEncodable(previous: $exception);
    }
}
