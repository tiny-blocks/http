<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;

/**
 * Attempt already made to send a request, whether it was answered or interrupted.
 */
interface Attempt
{
    /**
     * Returns the classification of the failure.
     *
     * @return AttemptOutcome|null The classification, or null when the attempt succeeded.
     */
    public function outcome(): ?AttemptOutcome;

    /**
     * Returns what the attempt gave.
     *
     * @return ResponseInterface The response that answered the attempt.
     * @throws NetworkExceptionInterface If no response answered the attempt.
     */
    public function response(): ResponseInterface;

    /**
     * Tells whether another attempt is worthwhile.
     *
     * @param AttemptOutcome $outcome The classification of the failure.
     * @return bool True when the failure can be transient, otherwise false.
     */
    public function isRetryable(AttemptOutcome $outcome): bool;

    /**
     * Returns the delay the response announces.
     *
     * @return int|null The delay in microseconds, or null when none is announced.
     */
    public function announcedDelay(): ?int;
}
