<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Internal\RedactedText;

/**
 * Raised when the body of a server request cannot be read to its end, such as when its stream was already closed.
 *
 * <p>The failure of the stream is preserved as the previous throwable.</p>
 */
final class RequestBodyIsIncomplete extends RuntimeException implements HttpFailure
{
    private const string REASON_TEMPLATE = 'Request body could not be read to its end: %s';

    private function __construct(RuntimeException $previous)
    {
        $template = RequestBodyIsIncomplete::REASON_TEMPLATE;
        $reason = RedactedText::from(text: $previous->getMessage());

        parent::__construct(message: sprintf($template, $reason->toString()), previous: $previous);
    }

    /**
     * Creates a RequestBodyIsIncomplete from the failure of the stream.
     *
     * @param RuntimeException $exception The failure raised by the stream, kept as the previous throwable.
     * @return RequestBodyIsIncomplete The composed exception carrying the message of the original failure, without the
     *                                  user info and the query of the URLs in it.
     */
    public static function from(RuntimeException $exception): RequestBodyIsIncomplete
    {
        return new RequestBodyIsIncomplete(previous: $exception);
    }
}
