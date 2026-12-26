<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedElements;

final readonly class ElementLines
{
    private const int BYTE_LIMIT = 8192;
    private const int ELEMENT_LIMIT = 64;
    private const string ELEMENT_PATTERN = '/\G(?<element>(?:[^",]++|"(?:[^"\\\\]++|\\\\.)*+")*+)(?:,|\z)/s';
    private const string OPTIONAL_WHITESPACE = " \t";

    public function __construct(private array $lines)
    {
    }

    public function elements(): ForwardedElements
    {
        if (strlen(implode('', $this->lines)) > ElementLines::BYTE_LIMIT) {
            throw ForwardedIsInvalid::oversized();
        }

        $values = [];
        $grammar = new Grammar(tokenPattern: ElementLines::ELEMENT_PATTERN);

        foreach ($grammar->tokensOfEach(values: $this->lines) as $token) {
            $value = trim($token['element'], ElementLines::OPTIONAL_WHITESPACE);

            if ($value !== '') {
                $values[] = $value;
            }
        }

        if (count($values) > ElementLines::ELEMENT_LIMIT) {
            throw ForwardedIsInvalid::oversized();
        }

        return ForwardedElements::createFrom(
            elements: Collection::createFrom(elements: $values)->map(transformations: ForwardedElement::from(...))
        );
    }
}
