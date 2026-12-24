<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Resilience;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Internal\Client\Resilience\RetryLoop;
use TinyBlocks\Time\MonotonicClock;

/**
 * PSR-18 decorator that retries transient failures with a configurable {@see Backoff}.
 *
 * <p>A network failure, a server error (HTTP 5xx) or a 408 Request Timeout is retried until the
 * attempt ceiling is reached, sleeping the backoff delay between attempts. Any other client error
 * (HTTP 4xx) is not retried, and the response is returned as is, except a 429 under a
 * {@see RetryAfter} policy.
 * Any other failure raised by the decorated client propagates immediately. When the attempts
 * are exhausted, the last response is returned or the last failure is rethrown.</p>
 *
 * <p>Every failed attempt, the final one included, is reported to the configured
 * {@see RetryListener} with its elapsed interval, {@see AttemptOutcome}, request, and
 * attempt number.</p>
 *
 * <p>With a {@see RetryAfter} policy, a 429 is retried as well, and a 429 or 503 waits the delay
 * its <code>Retry-After</code> header announces instead of the backoff delay.</p>
 *
 * <p>No reference to a response discarded for a retry is kept, so it is released before the wait
 * for the next attempt, and its stream closes once nothing else references it. A body that a later
 * or returned response shares stays open, because that response still references its stream.</p>
 */
final readonly class RetryingClient implements ClientInterface
{
    private RetryLoop $loop;

    public function __construct(
        MonotonicClock $clock,
        ClientInterface $client,
        Backoff $backoff,
        Sleeper $sleeper,
        RetryListener $listener,
        int $maxAttempts,
        ?RetryAfter $retryAfter = null
    ) {
        $this->loop = new RetryLoop(
            clock: $clock,
            client: $client,
            backoff: $backoff,
            sleeper: $sleeper,
            listener: $listener,
            retryAfter: $retryAfter,
            maxAttempts: $maxAttempts
        );
    }

    /**
     * Returns a fluent builder used to assemble a RetryingClient.
     *
     * <p>A PSR-18 client must be supplied through the builder before calling build(),
     * otherwise ClientNotConfigured is raised. Every other collaborator falls back to
     * an opinionated default resolved by the builder.</p>
     *
     * @return RetryingClientBuilder A new, empty builder.
     */
    public static function create(): RetryingClientBuilder
    {
        return new RetryingClientBuilder();
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return $this->loop->run(request: $request);
    }
}
