<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;
use SensitiveParameter;
use TinyBlocks\Http\Internal\RedactedUrl;

/**
 * Raised when a base URL passed to <code>Http::with()</code> or <code>HttpBuilder::withBaseUrl()</code>
 * fails validation.
 *
 * Accepted forms are the empty string and absolute URLs beginning with <code>http://</code> or
 * <code>https://</code>. Protocol-relative URLs, non-HTTP schemes, URLs without a valid host and port,
 * and URLs carrying control characters or a fragment are rejected. A fragment is never sent to a server,
 * so the path of a request added after it would be lost.
 */
final class BaseUrlIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string REASON_TEMPLATE = 'Base URL <%s> is invalid. Only an empty string and an http:// or '
        . 'https:// URL with a valid host and port and no fragment are accepted.';

    private function __construct(#[SensitiveParameter] string $url)
    {
        $template = BaseUrlIsInvalid::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, RedactedUrl::from(url: $url)->toString()));
    }

    /**
     * Creates a BaseUrlIsInvalid signaling that the given URL does not satisfy the accepted forms.
     *
     * @param string $url The offending base URL.
     * @return BaseUrlIsInvalid The composed exception describing the invalid base URL.
     */
    public static function for(#[SensitiveParameter] string $url): BaseUrlIsInvalid
    {
        return new BaseUrlIsInvalid(url: $url);
    }
}
