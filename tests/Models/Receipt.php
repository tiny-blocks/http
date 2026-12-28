<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Models;

use JsonSerializable;

final readonly class Receipt implements JsonSerializable
{
    public function __construct(public string $code)
    {
    }

    public function jsonSerialize(): array
    {
        return ['receipt' => new Fee(cents: 5)];
    }
}
