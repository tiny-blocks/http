<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Closure;
use TinyBlocks\Http\Client\Resilience\Sleeper;

final class ReleaseProbingSleeper implements Sleeper
{
    private array $sleeps = [];

    public function __construct(private readonly Closure $isReleased)
    {
    }

    public function sleep(int $microseconds): void
    {
        $this->sleeps[] = ['microseconds' => $microseconds, 'released' => ($this->isReleased)()];
    }

    public function sleeps(): array
    {
        return $this->sleeps;
    }
}
