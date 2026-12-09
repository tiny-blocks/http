<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;

/**
 * Raised when the stream of a streamed response is asked for after its body was read whole.
 *
 * <p>Reading the body of a streamed response through <code>body()</code> or <code>content()</code>
 * consumes and closes its stream. The content stays readable through those two methods.</p>
 */
final class ResponseStreamIsConsumed extends RuntimeException implements HttpException
{
    private const string REASON = 'The response stream was read whole and closed. Read it through content() or body().';

    private function __construct()
    {
        parent::__construct(message: ResponseStreamIsConsumed::REASON);
    }

    /**
     * Creates a ResponseStreamIsConsumed.
     *
     * @return ResponseStreamIsConsumed The composed exception describing the consumed stream.
     */
    public static function create(): ResponseStreamIsConsumed
    {
        return new ResponseStreamIsConsumed();
    }
}
