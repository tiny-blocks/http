<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;
use SensitiveParameter;
use TinyBlocks\Http\Internal\RedactedUrl;

/**
 * Raised when only https base URLs are accepted and the base URL is empty or uses another scheme.
 *
 * <p>The restriction comes from <code>HttpBuilder::withBaseUrlSchemes()</code> or from the schemes given to
 * <code>Http::with()</code>. The message names the base URL without its user, password, query, and fragment. The path
 * is kept as given, so a secret in it is not removed.</p>
 */
final class BaseUrlIsNotHttps extends InvalidArgumentException implements HttpFailure
{
    private const string REASON_TEMPLATE = 'Base URL <%s> is not https. An http:// or empty base URL is refused when '
        . 'only https is accepted.';

    private function __construct(#[SensitiveParameter] string $url)
    {
        $template = BaseUrlIsNotHttps::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, RedactedUrl::from(url: $url)->toString()));
    }

    /**
     * Creates a BaseUrlIsNotHttps signaling that the given base URL does not use https.
     *
     * <p>The message names the base URL without its user, password, query, and fragment. The path is kept as given, so
     * a secret in it is not removed.</p>
     *
     * @param string $url The refused base URL.
     * @return BaseUrlIsNotHttps The composed exception describing the refused base URL.
     */
    public static function for(#[SensitiveParameter] string $url): BaseUrlIsNotHttps
    {
        return new BaseUrlIsNotHttps(url: $url);
    }
}
