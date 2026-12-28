<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;

final readonly class Proto
{
    private const string PATTERN = '/^[a-z][a-z\d+\-.]*$/iD';

    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] string $value): Proto
    {
        if (preg_match(Proto::PATTERN, $value) !== 1) {
            throw ForwardedIsInvalid::proto();
        }

        return new Proto(value: strtolower($value));
    }

    public function toString(): string
    {
        return $this->value;
    }
}
