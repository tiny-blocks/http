<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Cookies;

use TinyBlocks\Http\Exceptions\CookieDomainIsInvalid;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class CookieDomain
{
    private const string FORBIDDEN_CHARACTERS = " \t;,\"\\";

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): CookieDomain
    {
        if (ControlCharacters::in(text: $value)->arePresent()) {
            throw CookieDomainIsInvalid::for(domain: $value);
        }

        if (strpbrk($value, CookieDomain::FORBIDDEN_CHARACTERS) !== false) {
            throw CookieDomainIsInvalid::for(domain: $value);
        }

        return new CookieDomain(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
