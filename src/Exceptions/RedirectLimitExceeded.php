<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use TinyBlocks\Http\Internal\RedactedUrl;

/**
 * Raised when a response still redirects after the hops a {@see RedirectPolicy} allows were followed.
 *
 * <p>A PSR-18 request exception: <code>getRequest()</code> returns the last request sent, the one whose
 * response redirected once more, as it was sent, whatever its method. The message names its URL without the user
 * info and the query.</p>
 */
final class RedirectLimitExceeded extends RuntimeException implements HttpException, RequestExceptionInterface
{
    private const string REASON_TEMPLATE = 'Redirect limit of %d hops exceeded at "%s".';

    private function __construct(int $maxHops, private readonly RequestInterface $request)
    {
        $template = RedirectLimitExceeded::REASON_TEMPLATE;
        $target = RedactedUrl::from(url: (string)$request->getUri())->toString();

        parent::__construct(message: sprintf($template, $maxHops, $target));
    }

    /**
     * Creates a RedirectLimitExceeded from the hop ceiling and the request answered with one more redirect.
     *
     * @param int $maxHops The number of hops the policy allows.
     * @param RequestInterface $request The request whose response redirected once more.
     * @return RedirectLimitExceeded The composed exception describing the exceeded limit.
     */
    public static function after(int $maxHops, RequestInterface $request): RedirectLimitExceeded
    {
        return new RedirectLimitExceeded(maxHops: $maxHops, request: $request);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
