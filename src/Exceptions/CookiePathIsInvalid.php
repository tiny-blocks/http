<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Internal\ControlCharacters;

/**
 * Raised when the path of a cookie carries a control character, a semicolon, or a comma.
 */
final class CookiePathIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string REASON_TEMPLATE = 'Cookie path <%s> is invalid. A path must not contain control characters, '
        . 'semicolons, or commas.';

    private function __construct(string $path)
    {
        $template = CookiePathIsInvalid::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, ControlCharacters::in(text: $path)->escaped()));
    }

    /**
     * Creates a CookiePathIsInvalid signaling that the given path cannot be the path of a cookie.
     *
     * @param string $path The offending path.
     * @return CookiePathIsInvalid The composed exception describing the invalid path.
     */
    public static function for(string $path): CookiePathIsInvalid
    {
        return new CookiePathIsInvalid(path: $path);
    }
}
