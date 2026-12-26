<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use TinyBlocks\Http\Internal\RedactedUrl;

/**
 * Raised when a redirect points at a target a {@see RedirectPolicy} does not follow.
 *
 * <p>A target is followed only when it resolves to a valid absolute URL, with a host, over a scheme the
 * policy allows: <code>http</code> or <code>https</code>, or <code>https</code> alone for an https-only
 * policy and for a request over https under a policy without downgrade. A target the PSR-17 factory cannot
 * build a URI from, such as one with a port out of range, is refused too. A PSR-18 request exception:
 * <code>getRequest()</code> returns the request that was redirected, as it was sent, whatever its method,
 * and the message names the target without its user info and query.</p>
 */
final class RedirectTargetRefused extends RuntimeException implements HttpException, RequestExceptionInterface
{
    private const string REASON_TEMPLATE = 'Redirect target "%s" is not a valid absolute URL over an allowed scheme.';

    private function __construct(string $target, private readonly RequestInterface $request)
    {
        $template = RedirectTargetRefused::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, RedactedUrl::from(url: $target)->toString()));
    }

    /**
     * Creates a RedirectTargetRefused from the resolved target the policy does not follow.
     *
     * @param string $target The redirect target, resolved against the request that was redirected.
     * @param RequestInterface $request The request whose response redirected to the target.
     * @return RedirectTargetRefused The composed exception describing the refused target.
     */
    public static function for(string $target, RequestInterface $request): RedirectTargetRefused
    {
        return new RedirectTargetRefused(target: $target, request: $request);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
