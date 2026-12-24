<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

/**
 * Schemes accepted in the base URL of an Http client.
 */
enum BaseUrlSchemes: string
{
    case HTTPS_ONLY = 'https-only';
    case HTTP_AND_HTTPS = 'http-and-https';

    /**
     * Tells whether the base URL uses one of these schemes, whatever its case.
     *
     * <p>An empty base URL names no scheme. <code>HTTP_AND_HTTPS</code> accepts it, and <code>HTTPS_ONLY</code>
     * refuses it, because nothing in it says the requests leave over https.</p>
     *
     * @param string $baseUrl The base URL.
     * @return bool True when the base URL is accepted, otherwise false.
     */
    public function accepts(string $baseUrl): bool
    {
        $pattern = match ($this) {
            self::HTTPS_ONLY     => '#^https://#i',
            self::HTTP_AND_HTTPS => '#^(?:https?://|\z)#i'
        };

        return preg_match($pattern, $baseUrl) === 1;
    }
}
