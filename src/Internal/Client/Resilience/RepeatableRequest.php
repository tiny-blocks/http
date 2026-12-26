<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;

final readonly class RepeatableRequest
{
    private function __construct(
        private RetryScope $scope,
        private RequestInterface $request,
        private ?int $bodySize,
        private int $maxAttempts
    ) {
    }

    public static function from(RetryScope $scope, RequestInterface $request, int $maxAttempts): RepeatableRequest
    {
        return new RepeatableRequest(
            scope: $scope,
            request: $request,
            bodySize: $request->getBody()->getSize(),
            maxAttempts: $maxAttempts
        );
    }

    public function rewind(): void
    {
        $body = $this->request->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }
    }

    public function isRepeatableAfter(Attempt $attempt, AttemptOutcome $outcome, int $attemptNumber): bool
    {
        return $attemptNumber < $this->maxAttempts
            && $attempt->isRetryable(outcome: $outcome)
            && $this->scope->covers(request: $this->request)
            && ($this->bodySize === 0 || $this->request->getBody()->isSeekable());
    }
}
