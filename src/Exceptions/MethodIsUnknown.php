<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Internal\ControlCharacters;

/**
 * Raised when the method of a server request is one the {@see Method} enum does not name, such as PROPFIND.
 *
 * <p>Method names are case-sensitive, so <code>get</code> has no named case either. Every other part of the request
 * stays readable, and the method itself can be read from the PSR-7 request.</p>
 */
final class MethodIsUnknown extends RuntimeException implements HttpException
{
    private const string REASON_TEMPLATE = 'Method <%s> has no named Method case.';

    private function __construct(string $method)
    {
        $template = MethodIsUnknown::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, ControlCharacters::in(text: $method)->escaped()));
    }

    /**
     * Creates a MethodIsUnknown from the method the enum does not name.
     *
     * @param string $method The method of the request, as it was received.
     * @return MethodIsUnknown The composed exception describing the unknown method.
     */
    public static function for(string $method): MethodIsUnknown
    {
        return new MethodIsUnknown(method: $method);
    }
}
