<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use BackedEnum;
use SensitiveParameter;
use Stringable;
use TinyBlocks\Http\Attribute;
use TinyBlocks\Http\Internal\Client\Exceptions\PathParameterIsInvalid;

final readonly class PathParameter
{
    private const array REFUSED_TEXTS = ['', '.', '..'];

    private function __construct(private string $name, #[SensitiveParameter] private string $text)
    {
    }

    public static function from(string $name, #[SensitiveParameter] mixed $value): PathParameter
    {
        $text = match (true) {
            $value instanceof BackedEnum => (string)$value->value,
            $value instanceof Stringable => (string)$value,
            default                      => Attribute::from(value: $value)->toString()
        };

        return new PathParameter(name: $name, text: $text);
    }

    public function encodedFor(string $path): string
    {
        return in_array($this->text, PathParameter::REFUSED_TEXTS, true)
            ? throw PathParameterIsInvalid::refused(name: $this->name, path: $path)
            : rawurlencode($this->text);
    }
}
