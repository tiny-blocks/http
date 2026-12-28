<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Encoding;

final class ResolvedArrays
{
    private const int MAX_DEPTH = 64;

    private int $depth = 0;

    public function resolve(array $elements, Resolution $resolution): array
    {
        $this->depth++;
        $replacements = [];

        foreach ($elements as $key => $element) {
            if (!is_scalar($element) && ($resolved = $resolution->resolve(value: $element)) !== $element) {
                $replacements[$key] = $resolved;
            }
        }

        $this->depth--;

        return $replacements === [] ? $elements : array_replace($elements, $replacements);
    }

    public function isWithinDepth(): bool
    {
        return $this->depth < ResolvedArrays::MAX_DEPTH;
    }
}
