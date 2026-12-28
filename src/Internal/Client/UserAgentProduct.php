<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\UserAgentProductIsEmpty;
use TinyBlocks\Http\Exceptions\UserAgentValueIsInvalid;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class UserAgentProduct
{
    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] string $value): UserAgentProduct
    {
        if ($value === '') {
            throw UserAgentProductIsEmpty::create();
        }

        if (str_contains($value, '/') || ControlCharacters::in(text: $value)->arePresent()) {
            throw UserAgentValueIsInvalid::for(value: $value);
        }

        return new UserAgentProduct(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
