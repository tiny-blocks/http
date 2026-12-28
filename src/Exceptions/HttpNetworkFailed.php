<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use Psr\Http\Client\NetworkExceptionInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Internal\RedactedText;
use TinyBlocks\Http\Internal\RedactedUrl;
use TinyBlocks\Http\Method;

/**
 * Raised when the transport could not deliver a request due to a network-level failure such as
 * DNS resolution failure, connection refused, or timeout, or when the connection failed while the response was read.
 *
 * Wraps the underlying PSR-18 <code>NetworkExceptionInterface</code>, or the {@see ResponseBodyIsIncomplete} of the
 * response, when produced by the network transport.
 */
final class HttpNetworkFailed extends RuntimeException implements TransportFailure
{
    private const string REASON_TEMPLATE = 'Network failure for %s %s: %s';

    private readonly string $reason;

    private function __construct(
        #[SensitiveParameter] private readonly string $url,
        private readonly Method $method,
        #[SensitiveParameter] string $reason,
        ?Throwable $previous = null
    ) {
        $template = HttpNetworkFailed::REASON_TEMPLATE;
        $target = RedactedUrl::from(url: $url)->toString();
        $this->reason = RedactedText::from(text: $reason)->toString();

        parent::__construct(message: sprintf($template, $method->value, $target, $this->reason), previous: $previous);
    }

    /**
     * Creates an HttpNetworkFailed from a URL, HTTP method, reason, and optional previous throwable.
     *
     * @param string $url The URL of the failed request.
     * @param Method $method The HTTP method of the failed request.
     * @param string $reason The transport-level reason for the failure.
     * @param Throwable|null $previous The previous throwable preserved in the exception chain, if any.
     * @return HttpNetworkFailed The composed network-failure exception.
     */
    public static function from(
        #[SensitiveParameter] string $url,
        Method $method,
        #[SensitiveParameter] string $reason,
        ?Throwable $previous = null
    ): HttpNetworkFailed {
        return new HttpNetworkFailed(url: $url, method: $method, reason: $reason, previous: $previous);
    }

    /**
     * Creates an HttpNetworkFailed from a Request and a PSR-18 network exception.
     *
     * @param Request $request The outbound request that triggered the failure.
     * @param NetworkExceptionInterface $exception The PSR-18 network exception preserved as the previous throwable.
     * @return HttpNetworkFailed The composed network-failure exception wrapping the original cause.
     */
    public static function fromClientException(
        Request $request,
        NetworkExceptionInterface $exception
    ): HttpNetworkFailed {
        return HttpNetworkFailed::from(
            url: $request->url(),
            method: $request->method(),
            reason: $exception->getMessage(),
            previous: $exception
        );
    }

    public function url(): string
    {
        return $this->url;
    }

    public function method(): Method
    {
        return $this->method;
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
