<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Resilience;

use TinyBlocks\Time\Instant;
use TinyBlocks\Time\WallClock as CalendarClock;

/**
 * Source of the current wall-clock time, read to turn a Retry-After HTTP date into a delay.
 *
 * <p>Distinct from the monotonic clock that measures each attempt: an HTTP date names a moment
 * on the calendar, so it can only be compared with the calendar time.</p>
 *
 * <p>An implementation is also a <code>TinyBlocks\Time\WallClock</code>, and any implementation of that contract
 * can be given to {@see RetryAfter::withClock()}.</p>
 */
interface WallClock extends CalendarClock
{
    /**
     * Returns the current instant.
     *
     * @return Instant The current moment, in UTC.
     */
    public function now(): Instant;
}
