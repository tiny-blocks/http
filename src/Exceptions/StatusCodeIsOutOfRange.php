<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;

/**
 * Raised when the status code given to a server response is not from 100 to 599.
 */
final class StatusCodeIsOutOfRange extends InvalidArgumentException implements HttpException
{
    private const string REASON_TEMPLATE = 'Status code <%d> is out of range. It must be from 100 to 599.';

    private function __construct(int $code)
    {
        $template = StatusCodeIsOutOfRange::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $code));
    }

    /**
     * Creates a StatusCodeIsOutOfRange from the refused status code.
     *
     * @param int $code The status code that is out of range.
     * @return StatusCodeIsOutOfRange The composed exception describing the refused status code.
     */
    public static function for(int $code): StatusCodeIsOutOfRange
    {
        return new StatusCodeIsOutOfRange(code: $code);
    }
}
