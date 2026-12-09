<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Resilience;

use TinyBlocks\Time\Instant;

/**
 * Source of the current wall-clock time, read to turn a Retry-After HTTP date into a delay.
 *
 * <p>Distinct from the monotonic clock that measures each attempt: an HTTP date names a moment
 * on the calendar, so it can only be compared with the calendar time.</p>
 */
interface WallClock
{
    /**
     * Returns the current instant.
     *
     * @return Instant The current moment, in UTC.
     */
    public function now(): Instant;
}
