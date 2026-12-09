<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a Retry-After policy is given a negative maximum wait.
 */
final class RetryAfterMaximumIsNegative extends InvalidArgumentException implements HttpException
{
    private const string REASON_TEMPLATE = 'Retry-After maximum of %d seconds is negative.';

    private function __construct(int $seconds)
    {
        $template = RetryAfterMaximumIsNegative::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, $seconds));
    }

    /**
     * Creates a RetryAfterMaximumIsNegative from the negative maximum given.
     *
     * @param int $seconds The negative maximum wait, in seconds.
     * @return RetryAfterMaximumIsNegative The composed exception describing the invalid maximum.
     */
    public static function for(int $seconds): RetryAfterMaximumIsNegative
    {
        return new RetryAfterMaximumIsNegative(seconds: $seconds);
    }
}
