<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Resilience\Backoff;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Http\Client\Resilience\Sleeper;
use TinyBlocks\Time\MonotonicClock;
use TinyBlocks\Time\Stopwatch;

final readonly class RetryLoop
{
    public function __construct(
        private MonotonicClock $clock,
        private RetryScope $scope,
        private Backoff $backoff,
        private Sleeper $sleeper,
        private AttemptDispatch $dispatch,
        private RetryListener $listener,
        private int $maxAttempts
    ) {
    }

    public function run(RequestInterface $request): ResponseInterface
    {
        $repeatable = RepeatableRequest::from(scope: $this->scope, request: $request, maxAttempts: $this->maxAttempts);

        for ($attemptNumber = 1; true; $attemptNumber++) {
            $stopwatch = Stopwatch::start(clock: $this->clock);
            $attempt = $this->dispatch->send(request: $request);
            $outcome = $attempt->outcome();

            if (is_null($outcome)) {
                return $attempt->response();
            }

            $this->listener->attemptFailed(
                elapsed: $stopwatch->elapsed(),
                outcome: $outcome,
                request: $request,
                attemptNumber: $attemptNumber
            );

            $isRepeatable = $repeatable->isRepeatableAfter(
                attempt: $attempt,
                outcome: $outcome,
                attemptNumber: $attemptNumber
            );

            if (!$isRepeatable) {
                return $attempt->response();
            }

            $delay = ($attempt->announcedDelay() ?? $this->backoff->delayFor(attempt: $attemptNumber));
            unset($attempt);
            $repeatable->rewind();
            $this->sleeper->sleep(microseconds: $delay);
        }
    }

    public function within(RetryScope $scope): RetryLoop
    {
        return clone($this, ['scope' => $scope]);
    }
}
