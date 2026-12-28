<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Cookies;

use TinyBlocks\Http\Exceptions\CookieNameIsInvalid;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class CookieName
{
    private const string TOKEN_SEPARATORS = "()<>@,;:\\\"/[]?={} \t";

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): CookieName
    {
        if ($value === '' || ControlCharacters::in(text: $value)->arePresent()) {
            throw CookieNameIsInvalid::for(name: $value);
        }

        if (strpbrk($value, CookieName::TOKEN_SEPARATORS) !== false) {
            throw CookieNameIsInvalid::for(name: $value);
        }

        return new CookieName(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function requiredAttributes(): CookieAttributes
    {
        return (CookiePrefix::of(name: $this->value)?->requiredAttributes() ?? CookieAttributes::none());
    }
}
