<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use TinyBlocks\Http\MaxAge;

final class MaxAgeSeconds
{
    private function __construct()
    {
    }

    public static function of(int|MaxAge $maxAge): int
    {
        return is_int($maxAge) ? max(0, $maxAge) : $maxAge->value;
    }
}
