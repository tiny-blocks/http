<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a header value contains characters that would enable header injection.
 *
 * Any value containing a control character other than horizontal tab is rejected. This
 * covers carriage return, line feed, and other ASCII control codes that allow an attacker to
 * inject additional response headers. The message never carries the value, which can be a credential.
 */
final class HeaderValueIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string REASON = 'Header value is invalid. Values must not contain control characters '
        . 'other than horizontal tab (0x09).';

    private function __construct()
    {
        parent::__construct(message: HeaderValueIsInvalid::REASON);
    }

    /**
     * Creates a HeaderValueIsInvalid signaling that the given value contains a forbidden control character.
     *
     * @param string $value The offending header value, left out of the message.
     * @return HeaderValueIsInvalid The composed exception describing the invalid header value.
     */
    public static function for(string $value): HeaderValueIsInvalid
    {
        return new HeaderValueIsInvalid();
    }
}
