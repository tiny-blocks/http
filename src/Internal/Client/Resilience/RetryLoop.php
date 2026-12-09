<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\Backoff;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Http\Client\Resilience\Sleeper;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Stopwatch;

final readonly class RetryLoop
{
    public function __construct(
        private MonotonicClock $clock,
        private ClientInterface $client,
        private Backoff $backoff,
        private Sleeper $sleeper,
        private RetryListener $listener,
        private ?RetryAfter $retryAfter,
        private int $maxAttempts
    ) {
    }

    public function run(RequestInterface $request): ResponseInterface
    {
        for ($attemptNumber = 1; true; $attemptNumber++) {
            $stopwatch = Stopwatch::start(clock: $this->clock);
            $response = $this->attempt(request: $request, stopwatch: $stopwatch, attemptNumber: $attemptNumber);
            $stops = $this->stops(
                request: $request,
                response: $response,
                stopwatch: $stopwatch,
                attemptNumber: $attemptNumber
            );

            if ($stops) {
                return $response;
            }

            $delay = $this->delayAfter(response: $response, attemptNumber: $attemptNumber);
            unset($response);
            $this->sleeper->sleep(microseconds: $delay);
        }
    }

    private function stops(
        RequestInterface $request,
        ?ResponseInterface $response,
        Stopwatch $stopwatch,
        int $attemptNumber
    ): bool {
        if (is_null($response)) {
            return false;
        }

        $outcome = AttemptOutcome::fromStatusCode(statusCode: $response->getStatusCode());

        if (is_null($outcome)) {
            return true;
        }

        $this->recordFailure(
            outcome: $outcome,
            request: $request,
            stopwatch: $stopwatch,
            attemptNumber: $attemptNumber
        );
        $isRetryable = $outcome->isRetryable() || ($this->retryAfter?->covers(response: $response) ?? false);

        return !$isRetryable || $attemptNumber >= $this->maxAttempts;
    }

    private function attempt(RequestInterface $request, Stopwatch $stopwatch, int $attemptNumber): ?ResponseInterface
    {
        try {
            return $this->client->sendRequest($request);
        } catch (NetworkExceptionInterface $exception) {
            $this->recordFailure(
                outcome: AttemptOutcome::fromThrowable(throwable: $exception),
                request: $request,
                stopwatch: $stopwatch,
                attemptNumber: $attemptNumber
            );

            if ($attemptNumber >= $this->maxAttempts) {
                throw $exception;
            }

            return null;
        }
    }

    private function delayAfter(?ResponseInterface $response, int $attemptNumber): int
    {
        $delay = is_null($response) ? null : $this->retryAfter?->delayFor(response: $response);

        return ($delay ?? $this->backoff->delayFor(attempt: $attemptNumber));
    }

    private function recordFailure(
        AttemptOutcome $outcome,
        RequestInterface $request,
        Stopwatch $stopwatch,
        int $attemptNumber
    ): void {
        $this->listener->attemptFailed(
            elapsed: $stopwatch->elapsed(),
            outcome: $outcome,
            request: $request,
            attemptNumber: $attemptNumber
        );
    }
}
