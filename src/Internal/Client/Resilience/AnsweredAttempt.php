<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\RetryAfter;

final readonly class AnsweredAttempt implements Attempt
{
    public function __construct(private ResponseInterface $response, private ?RetryAfter $retryAfter)
    {
    }

    public function outcome(): ?AttemptOutcome
    {
        return AttemptOutcome::fromStatusCode(statusCode: $this->response->getStatusCode());
    }

    public function response(): ResponseInterface
    {
        return $this->response;
    }

    public function isRetryable(AttemptOutcome $outcome): bool
    {
        return $outcome->isRetryable() || ($this->retryAfter?->covers(response: $this->response) ?? false);
    }

    public function announcedDelay(): ?int
    {
        return $this->retryAfter?->delayFor(response: $this->response);
    }
}
