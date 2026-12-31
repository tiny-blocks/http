<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Resilience;

use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\RetryAfterMaximumIsNegative;
use TinyBlocks\Http\Internal\Client\Resilience\RetryAfterHeader;
use TinyBlocks\Time\SystemWallClock;
use TinyBlocks\Time\WallClock;

/**
 * Policy that waits the delay a 429 or 503 response announces in its <code>Retry-After</code> header.
 *
 * <p>The header is read in seconds and as an HTTP date in each of the three forms of RFC 9110
 * (IMF-fixdate, RFC 850 and asctime). The wait never exceeds the configured maximum, and a date
 * already past waits nothing. A response without a readable header waits the {@see Backoff}
 * delay. Given to a {@see RetryingClient}, the policy also makes a 429 retryable.</p>
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-10.2.3
 */
final readonly class RetryAfter
{
    private const string HEADER = 'Retry-After';

    private const array ANNOUNCING_STATUSES = [Code::TOO_MANY_REQUESTS->value, Code::SERVICE_UNAVAILABLE->value];

    private const int LONGEST_WAIT_SECONDS = 9223372036854;

    private const int MICROSECONDS_PER_SECOND = 1000000;

    private function __construct(private WallClock $clock, private int $maxSeconds)
    {
    }

    /**
     * Creates a RetryAfter that waits the announced delay, never more than the given number of seconds.
     *
     * <p>The current time, needed to read an HTTP date, comes from the system clock until another
     * one is given through <code>withClock()</code>. A maximum too large to be counted in microseconds
     * is lowered to the largest one that can, about 292 thousand years.</p>
     *
     * @param int $seconds The longest wait the policy allows, in seconds. With zero, a response announcing a
     *                     delay is retried at once, and one announcing none still waits the backoff delay.
     * @return RetryAfter The created instance.
     * @throws RetryAfterMaximumIsNegative If the maximum is negative.
     */
    public static function upTo(int $seconds): RetryAfter
    {
        if ($seconds < 0) {
            throw RetryAfterMaximumIsNegative::for(seconds: $seconds);
        }

        $maxSeconds = min($seconds, RetryAfter::LONGEST_WAIT_SECONDS);

        return new RetryAfter(clock: new SystemWallClock(), maxSeconds: $maxSeconds);
    }

    /**
     * Tells whether the response is one whose Retry-After this policy honors, a 429 or a 503.
     *
     * @param ResponseInterface $response The response of the failed attempt.
     * @return bool True when the status is 429 or 503, otherwise false.
     */
    public function covers(ResponseInterface $response): bool
    {
        return in_array($response->getStatusCode(), RetryAfter::ANNOUNCING_STATUSES, true);
    }

    /**
     * Returns the delay the response announces, in microseconds, or null when it announces none.
     *
     * <p>The wall clock is read only when the header carries an HTTP date.</p>
     *
     * @param ResponseInterface $response The response of the failed attempt.
     * @return int|null The delay applied before the next attempt, in microseconds, or null when the response
     *                  is not a 429 or 503 or carries no readable <code>Retry-After</code>.
     */
    public function delayFor(ResponseInterface $response): ?int
    {
        $seconds = $this->covers(response: $response)
            ? RetryAfterHeader::from(value: $response->getHeaderLine(RetryAfter::HEADER))
                ->secondsFrom(clock: $this->clock)
            : null;

        return is_null($seconds)
            ? null
            : (min(max(0, $seconds), $this->maxSeconds) * RetryAfter::MICROSECONDS_PER_SECOND);
    }

    /**
     * Returns a copy of the RetryAfter with the wall clock replaced.
     *
     * @param WallClock $clock The clock that tells the current time when the header carries an HTTP date.
     * @return RetryAfter A new instance reading the time from the given clock.
     */
    public function withClock(WallClock $clock): RetryAfter
    {
        return new RetryAfter(clock: $clock, maxSeconds: $this->maxSeconds);
    }
}
