<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

/**
 * SameSite attribute for an HTTP Set-Cookie header controlling cross-site request behavior.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Set-Cookie#samesitesamesite-value
 */
enum SameSite: string
{
    case LAX = 'Lax';
    case NONE = 'None';
    case STRICT = 'Strict';

    /**
     * Tells whether browsers accept a cookie with this attribute only when it is also Secure.
     *
     * @return bool True when the cookie must be Secure.
     */
    public function requiresSecure(): bool
    {
        return $this === SameSite::NONE;
    }
}
