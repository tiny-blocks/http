<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use TinyBlocks\Http\Exceptions\RetryAfterMaximumIsNegative;

final readonly class LongestWait
{
    private const int COUNTABLE_SECONDS = 9223372036854;
    private const int MICROSECONDS_PER_SECOND = 1000000;

    private function __construct(private int $seconds)
    {
    }

    public static function of(int $seconds): LongestWait
    {
        if ($seconds < 0) {
            throw RetryAfterMaximumIsNegative::for(seconds: $seconds);
        }

        return new LongestWait(seconds: min($seconds, LongestWait::COUNTABLE_SECONDS));
    }

    public function microsecondsFor(int $seconds): int
    {
        return (min(max(0, $seconds), $this->seconds) * LongestWait::MICROSECONDS_PER_SECOND);
    }
}
