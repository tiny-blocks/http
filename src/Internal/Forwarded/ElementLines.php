<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedElements;

final readonly class ElementLines
{
    private const string ELEMENT_PATTERN = '/\G(?<element>(?:[^",]++|"(?:[^"\\\\]++|\\\\.)*+")*+)(?:,|\z)/s';
    private const string OPTIONAL_WHITESPACE = " \t";

    public function __construct(private array $lines)
    {
    }

    public function elements(): ForwardedElements
    {
        $elements = Collection::createLazyFrom(elements: $this->lines)
            ->map(transformations: new Grammar(tokenPattern: ElementLines::ELEMENT_PATTERN)->tokensOf(...))
            ->flatten()
            ->map(transformations: static fn(array $token): string => trim(
                $token['element'],
                ElementLines::OPTIONAL_WHITESPACE
            ))
            ->filter(predicates: static fn(string $element): bool => $element !== '')
            ->map(transformations: ForwardedElement::from(...));

        return ForwardedElements::createFromEmpty()->add(...$elements);
    }
}
