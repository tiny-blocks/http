<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Models;

use Closure;
use TinyBlocks\Mapper\Serializable;

final readonly class Draft implements Serializable
{
    public function __construct(private Closure $fields)
    {
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR);
    }

    public function toArray(): array
    {
        return ($this->fields)();
    }
}
