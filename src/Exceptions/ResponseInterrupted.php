<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * Raised when the connection drops or times out after the response headers arrived.
 *
 * <p>A PSR-18 network exception: <code>getRequest()</code> returns the request sent, and the failure of the
 * decorated client is preserved as the previous throwable.</p>
 */
final class ResponseInterrupted extends RuntimeException implements HttpException, NetworkExceptionInterface
{
    private function __construct(private readonly RequestInterface $request, ClientExceptionInterface $exception)
    {
        parent::__construct(message: $exception->getMessage(), previous: $exception);
    }

    /**
     * Creates a ResponseInterrupted from the request sent and the failure of the client.
     *
     * @param RequestInterface $request The request whose response was interrupted.
     * @param ClientExceptionInterface $exception The failure of the client, preserved as the previous throwable.
     * @return ResponseInterrupted The composed exception carrying the message of the original failure.
     */
    public static function from(RequestInterface $request, ClientExceptionInterface $exception): ResponseInterrupted
    {
        return new ResponseInterrupted(request: $request, exception: $exception);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
