<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Internal\RedactedText;

/**
 * Raised when the body of a response cannot be read to its end, such as when the connection drops or times out.
 *
 * <p>The status and the headers had already arrived. The failure of the stream is preserved as the previous
 * throwable.</p>
 */
final class ResponseBodyIsIncomplete extends RuntimeException implements HttpException
{
    private const string REASON_TEMPLATE = 'Response body could not be read to its end: %s';

    private function __construct(RuntimeException $previous)
    {
        $template = ResponseBodyIsIncomplete::REASON_TEMPLATE;
        $reason = RedactedText::from(text: $previous->getMessage());

        parent::__construct(message: sprintf($template, $reason->toString()), previous: $previous);
    }

    /**
     * Creates a ResponseBodyIsIncomplete from the failure of the stream.
     *
     * @param RuntimeException $exception The failure raised by the stream, kept as the previous throwable.
     * @return ResponseBodyIsIncomplete The composed exception carrying the message of the original failure, without the
     *                                  user info and the query of the URLs in it.
     */
    public static function from(RuntimeException $exception): ResponseBodyIsIncomplete
    {
        return new ResponseBodyIsIncomplete(previous: $exception);
    }
}
