<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use TinyBlocks\Http\Client\Resilience\WallClock;
use TinyBlocks\Time\Instant;

final readonly class SystemWallClock implements WallClock
{
    public function now(): Instant
    {
        return Instant::now();
    }
}
