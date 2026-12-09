<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;

/**
 * Raised when a status code the {@see Code} enum does not name is asked for as a Code.
 *
 * <p>A response may carry any status the upstream sends, such as a 520 from a proxy. The integer status
 * stays readable through <code>statusCode()</code>. Only the conversion to the enum fails.</p>
 */
final class StatusCodeIsUnnamed extends RuntimeException implements HttpException
{
    private const string REASON_TEMPLATE = 'Status code %d has no named Code case.';

    private function __construct(int $statusCode)
    {
        $template = StatusCodeIsUnnamed::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $statusCode));
    }

    /**
     * Creates a StatusCodeIsUnnamed from the status code the enum does not name.
     *
     * @param int $statusCode The status code without a named Code case.
     * @return StatusCodeIsUnnamed The composed exception describing the unnamed status.
     */
    public static function for(int $statusCode): StatusCodeIsUnnamed
    {
        return new StatusCodeIsUnnamed(statusCode: $statusCode);
    }
}
