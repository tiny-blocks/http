<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;

final readonly class Grammar
{
    public function __construct(private string $tokenPattern)
    {
    }

    /**
     * @return Collection<array<int|string, string|null>>
     */
    public function tokensOf(string $value): Collection
    {
        preg_match_all($this->tokenPattern, $value, $matches, (PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL));

        $tokens = Collection::createFrom(elements: $matches);
        $matched = $tokens->map(transformations: static fn(array $token): string => $token[0]);

        return $matched->joinToString(separator: '') === $value ? $tokens : throw ForwardedIsInvalid::syntax();
    }
}
