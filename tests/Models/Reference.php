<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Models;

use Stringable;

final readonly class Reference implements Stringable
{
    public function __construct(private string $code)
    {
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
