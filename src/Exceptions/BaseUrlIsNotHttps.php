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
final class BaseUrlIsNotHttps extends InvalidArgumentException implements HttpException
{
    private const string REASON = 'Base URL is not https. An http:// or empty base URL is refused when only https is '
        . 'accepted.';
    private const string REASON_TEMPLATE = 'Base URL <%s> is not https. An http:// or empty base URL is refused when '
        . 'only https is accepted.';

    private function __construct(string $reason)
    {
        parent::__construct(message: $reason);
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
        $template = BaseUrlIsNotHttps::REASON_TEMPLATE;

        return new BaseUrlIsNotHttps(reason: sprintf($template, RedactedUrl::from(url: $url)->toString()));
    }

    /**
     * Creates a BaseUrlIsNotHttps signaling that a base URL does not use https, without naming it.
     *
     * <p>Prefer {@see BaseUrlIsNotHttps::for()}, whose message tells which base URL was refused.</p>
     *
     * @return BaseUrlIsNotHttps The composed exception describing the refusal.
     */
    public static function create(): BaseUrlIsNotHttps
    {
        return new BaseUrlIsNotHttps(reason: BaseUrlIsNotHttps::REASON);
    }
}
