<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use TinyBlocks\Http\Client\Resilience\WallClock;
use TinyBlocks\Time\Instant;

final readonly class FixedWallClock implements WallClock
{
    public function __construct(private Instant $instant)
    {
    }

    public function now(): Instant
    {
        return $this->instant;
    }
}
