<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Models;

use JsonSerializable;

final readonly class Charge implements JsonSerializable
{
    public function __construct(private mixed $details)
    {
    }

    public function jsonSerialize(): mixed
    {
        return $this->details;
    }
}
