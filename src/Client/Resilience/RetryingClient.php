<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Resilience;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Internal\Client\Resilience\AttemptDispatch;
use TinyBlocks\Http\Internal\Client\Resilience\RetryLoop;
use TinyBlocks\Http\Internal\Client\Resilience\RetryScope;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Sleeper;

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
 * <p><strong>Only a request that is safe to repeat is retried.</strong> A failed attempt may still have reached the
 * server, so a retried POST could be applied twice. A request is safe to repeat when its method is idempotent
 * (GET, HEAD, PUT, QUERY, DELETE, OPTIONS and TRACE), or when it carries an <code>Idempotency-Key</code>
 * header, which the server must honor. Any other is sent once, unless
 * {@see RetryingClient::withNonIdempotentRequests()} is asked for.</p>
 *
 * <p>The body is rewound before each new attempt. A request whose body cannot be rewound is sent once.</p>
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
            scope: RetryScope::IDEMPOTENT_REQUESTS,
            backoff: $backoff,
            sleeper: $sleeper,
            dispatch: new AttemptDispatch(client: $client, retryAfter: $retryAfter),
            listener: $listener,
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

    /**
     * Returns a copy of the RetryingClient that also retries the requests that are not safe to repeat.
     *
     * <p>They are the ones such as a POST or a PATCH without an <code>Idempotency-Key</code> header. The server may
     * apply one of them more than once.</p>
     *
     * @return RetryingClient A new instance retrying every request.
     */
    public function withNonIdempotentRequests(): RetryingClient
    {
        return clone($this, ['loop' => $this->loop->within(scope: RetryScope::ALL_REQUESTS)]);
    }
}
