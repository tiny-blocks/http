<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use TinyBlocks\Time\Instant;
use TinyBlocks\Time\Timezone;

final class HttpDateYear
{
    private const int CENTURY = 100;

    private const int YEARS_BEHIND = 49;

    private function __construct()
    {
    }

    public static function from(Instant $now, string $digits): int
    {
        if (strlen($digits) !== 2) {
            return intval($digits);
        }

        $century = HttpDateYear::CENTURY;
        $earliest = ($now->toLocalDate(zone: Timezone::utc())->year() - HttpDateYear::YEARS_BEHIND);

        return ($earliest + ((((intval($digits) - $earliest) % $century) + $century) % $century));
    }
}
