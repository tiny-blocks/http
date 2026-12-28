<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;
use TinyBlocks\Http\Internal\ControlCharacters;

/**
 * Raised when the domain of a cookie carries a character that is not allowed in a domain.
 */
final class CookieDomainIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string REASON_TEMPLATE = 'Cookie domain <%s> is invalid. A domain must not contain control '
        . 'characters, whitespace, semicolons, commas, double quotes, or backslashes.';

    private function __construct(string $domain)
    {
        $template = CookieDomainIsInvalid::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, ControlCharacters::in(text: $domain)->escaped()));
    }

    /**
     * Creates a CookieDomainIsInvalid signaling that the given domain cannot be the domain of a cookie.
     *
     * @param string $domain The offending domain.
     * @return CookieDomainIsInvalid The composed exception describing the invalid domain.
     */
    public static function for(string $domain): CookieDomainIsInvalid
    {
        return new CookieDomainIsInvalid(domain: $domain);
    }
}
