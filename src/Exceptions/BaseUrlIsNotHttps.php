<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;

/**
 * Raised when only https base URLs are accepted and the base URL is empty or uses another scheme.
 *
 * <p>The restriction comes from <code>HttpBuilder::withBaseUrlSchemes()</code>. The message leaves the base URL out,
 * since a URL can carry credentials.</p>
 */
final class BaseUrlIsNotHttps extends InvalidArgumentException implements HttpException
{
    private const string REASON = 'Base URL is not https. An http:// or empty base URL is refused when only https is '
        . 'accepted.';

    private function __construct()
    {
        parent::__construct(message: BaseUrlIsNotHttps::REASON);
    }

    /**
     * Creates a BaseUrlIsNotHttps signaling that the base URL does not use https.
     *
     * @return BaseUrlIsNotHttps The composed exception describing the refused base URL.
     */
    public static function create(): BaseUrlIsNotHttps
    {
        return new BaseUrlIsNotHttps();
    }
}
