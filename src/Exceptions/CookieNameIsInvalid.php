<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Internal\ControlCharacters;

/**
 * Raised when the name of a cookie is empty or carries a character that is not allowed in a name.
 */
final class CookieNameIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string REASON_TEMPLATE = 'Cookie name <%s> is invalid. A name must not be empty and must not contain '
        . 'control characters, whitespace, or any of the following separators: ( ) < > @ , ; : \\ " / [ ] ? = { }.';

    private function __construct(string $name)
    {
        $template = CookieNameIsInvalid::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, ControlCharacters::in(text: $name)->escaped()));
    }

    /**
     * Creates a CookieNameIsInvalid signaling that the given name cannot be the name of a cookie.
     *
     * @param string $name The offending name.
     * @return CookieNameIsInvalid The composed exception describing the invalid name.
     */
    public static function for(string $name): CookieNameIsInvalid
    {
        return new CookieNameIsInvalid(name: $name);
    }
}
