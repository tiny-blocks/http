<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\UserAgentValueIsInvalid;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class UserAgentVersion
{
    private function __construct(private ?string $value)
    {
    }

    public static function from(#[SensitiveParameter] ?string $value): UserAgentVersion
    {
        if (is_null($value) || $value === '') {
            return new UserAgentVersion(value: null);
        }

        if (ControlCharacters::in(text: $value)->arePresent()) {
            throw UserAgentValueIsInvalid::for(value: $value);
        }

        return new UserAgentVersion(value: $value);
    }

    public function toString(): ?string
    {
        return $this->value;
    }
}
