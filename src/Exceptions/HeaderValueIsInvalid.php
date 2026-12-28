<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Raised when a header value contains characters that would enable header injection, or has no text form.
 *
 * Any value containing a control character other than horizontal tab is rejected. This
 * covers carriage return, line feed, and other ASCII control codes that allow an attacker to
 * inject additional response headers. A value that is neither a text nor a number, such as an object or null, is
 * rejected too. The message never carries the value, which can be a credential.
 */
final class HeaderValueIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string TYPE_TEMPLATE = 'Header value of type <%s> is invalid. Give a string, a number, or a list '
        . 'of them.';
    private const string CONTROL_CHARACTERS_REASON = 'Header value is invalid. Values must not contain control '
        . 'characters other than horizontal tab (0x09).';

    private function __construct(string $reason)
    {
        parent::__construct(message: $reason);
    }

    /**
     * Creates a HeaderValueIsInvalid signaling that the given value contains a forbidden control character.
     *
     * @param string $value The offending header value, left out of the message.
     * @return HeaderValueIsInvalid The composed exception describing the invalid header value.
     */
    public static function for(#[SensitiveParameter] string $value): HeaderValueIsInvalid
    {
        return new HeaderValueIsInvalid(reason: HeaderValueIsInvalid::CONTROL_CHARACTERS_REASON);
    }

    /**
     * Creates a HeaderValueIsInvalid signaling that a value of the given type cannot be written as a header.
     *
     * @param string $type The name of the type of the offending value.
     * @return HeaderValueIsInvalid The composed exception describing the refused type.
     */
    public static function ofType(string $type): HeaderValueIsInvalid
    {
        $template = HeaderValueIsInvalid::TYPE_TEMPLATE;

        return new HeaderValueIsInvalid(reason: sprintf($template, $type));
    }
}
