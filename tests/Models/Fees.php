<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Models;

use JsonSerializable;
use TinyBlocks\Collection\Collection;

/**
 * @extends Collection<Fee>
 */
final class Fees extends Collection implements JsonSerializable
{
    public function jsonSerialize(): array
    {
        return ['count' => $this->count(), 'last' => $this->last()];
    }
}
