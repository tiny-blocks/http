<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Random\Randomizer;

final readonly class DoublingDelay
{
    private const int JITTER_PERCENT = 30;
    private const int LONGEST_EXPONENT = 41;
    private const int BASE_MICROSECONDS = 100000;

    private function __construct(private int $microseconds)
    {
    }

    public static function of(int $attempt): DoublingDelay
    {
        $exponent = min(max(0, ($attempt - 1)), DoublingDelay::LONGEST_EXPONENT);

        return new DoublingDelay(microseconds: (DoublingDelay::BASE_MICROSECONDS * (2 ** $exponent)));
    }

    public function jitteredBy(Randomizer $randomizer): int
    {
        $spread = intdiv(($this->microseconds * DoublingDelay::JITTER_PERCENT), 100);

        return ($this->microseconds + $randomizer->getInt(-$spread, $spread));
    }
}
