<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;

/**
 * Raised when the value of a cookie carries a character that is not allowed in a value.
 *
 * <p>The message never carries the value, which can be a credential.</p>
 */
final class CookieValueIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string REASON = 'Cookie value is invalid. A value must not contain control characters, '
        . 'whitespace, double quotes, commas, semicolons, or backslashes. Encode the value '
        . '(e.g., URL-encode or Base64) before passing it.';

    private function __construct()
    {
        parent::__construct(message: CookieValueIsInvalid::REASON);
    }

    /**
     * Creates a CookieValueIsInvalid signaling that a value cannot be the value of a cookie.
     *
     * @return CookieValueIsInvalid The composed exception describing the invalid value.
     */
    public static function create(): CookieValueIsInvalid
    {
        return new CookieValueIsInvalid();
    }
}
