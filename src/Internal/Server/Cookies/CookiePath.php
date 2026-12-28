<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Cookies;

use TinyBlocks\Http\Exceptions\CookiePathIsInvalid;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class CookiePath
{
    private const string FORBIDDEN_CHARACTERS = ";,";

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): CookiePath
    {
        if (ControlCharacters::in(text: $value)->arePresent()) {
            throw CookiePathIsInvalid::for(path: $value);
        }

        if (strpbrk($value, CookiePath::FORBIDDEN_CHARACTERS) !== false) {
            throw CookiePathIsInvalid::for(path: $value);
        }

        return new CookiePath(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
