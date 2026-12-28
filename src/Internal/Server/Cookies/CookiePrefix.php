<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Cookies;

enum CookiePrefix: string
{
    case HOST = '__Host-';
    case SECURE = '__Secure-';

    public static function of(string $name): ?CookiePrefix
    {
        return array_find(
            CookiePrefix::cases(),
            static fn(CookiePrefix $prefix): bool => stripos($name, $prefix->value) === 0
        );
    }

    public function requiredAttributes(): CookieAttributes
    {
        $secure = CookieAttributes::none()->secure();

        return match ($this) {
            self::HOST   => $secure->withPath(path: CookiePath::from(value: '/')),
            self::SECURE => $secure
        };
    }
}
