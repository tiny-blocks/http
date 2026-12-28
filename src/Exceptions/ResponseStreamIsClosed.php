<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;

/**
 * Raised when the body of a response is read after its stream was closed unread.
 *
 * <p>The stream of a streamed response is closed by <code>close()</code>, and by a first read of the
 * body that fails, such as one exceeding the byte ceiling. A PSR-7 stream closed or detached by hand counts too.
 * Either way the body was not read whole, so there is nothing left to read.</p>
 */
final class ResponseStreamIsClosed extends RuntimeException implements HttpException
{
    private const string REASON = 'The response stream is closed and its body was not read whole.';

    private function __construct()
    {
        parent::__construct(message: ResponseStreamIsClosed::REASON);
    }

    /**
     * Creates a ResponseStreamIsClosed.
     *
     * @return ResponseStreamIsClosed The composed exception describing the closed stream.
     */
    public static function create(): ResponseStreamIsClosed
    {
        return new ResponseStreamIsClosed();
    }
}
