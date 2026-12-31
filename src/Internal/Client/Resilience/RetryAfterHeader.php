<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use TinyBlocks\Time\Instant;
use TinyBlocks\Time\WallClock;

final readonly class RetryAfterHeader
{
    private const string SECONDS_PATTERN = '/\A\d+\z/';

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): RetryAfterHeader
    {
        return new RetryAfterHeader(value: $value);
    }

    public function secondsFrom(WallClock $clock): ?int
    {
        if (preg_match(RetryAfterHeader::SECONDS_PATTERN, $this->value) === 1) {
            return (int)$this->value;
        }

        $now = $clock->now();
        $moment = Instant::tryFromHttpDate(now: $now, value: $this->value);

        return is_null($moment) ? null : ($moment->toUnixSeconds() - $now->toUnixSeconds());
    }
}
