<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;

final readonly class InterruptedAttempt implements Attempt
{
    public function __construct(private NetworkExceptionInterface $failure)
    {
    }

    public function outcome(): AttemptOutcome
    {
        return AttemptOutcome::fromThrowable(throwable: $this->failure);
    }

    public function response(): ResponseInterface
    {
        throw $this->failure;
    }

    public function isRetryable(AttemptOutcome $outcome): bool
    {
        return $outcome->isRetryable();
    }

    public function announcedDelay(): ?int
    {
        return null;
    }
}
