<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Cookies;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\CookieValueIsInvalid;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class CookieValue
{
    private const string FORBIDDEN_CHARACTERS = " \t\",;\\";

    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] string $value): CookieValue
    {
        if (ControlCharacters::in(text: $value)->arePresent()) {
            throw CookieValueIsInvalid::create();
        }

        if (strpbrk($value, CookieValue::FORBIDDEN_CHARACTERS) !== false) {
            throw CookieValueIsInvalid::create();
        }

        return new CookieValue(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
