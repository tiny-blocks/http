<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use TinyBlocks\Http\Client\Resilience\WallClock;

final readonly class RetryAfterHeader
{
    private function __construct(private string $value)
    {
    }

    public static function from(string $value): RetryAfterHeader
    {
        return new RetryAfterHeader(value: $value);
    }

    public function secondsFrom(WallClock $clock): ?int
    {
        if (ctype_digit($this->value)) {
            return (int)$this->value;
        }

        return HttpDate::from(value: $this->value)?->secondsAfter(now: $clock->now());
    }
}
