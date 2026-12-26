<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

enum RedirectSchemes: string
{
    private const string HTTP = 'http';
    private const string HTTPS = 'https';

    case HTTPS_ONLY = 'https_only';
    case HTTP_AND_HTTPS = 'http_and_https';
    case WITHOUT_DOWNGRADE = 'without_downgrade';

    public function allowedFrom(string $scheme): array
    {
        $isUpgraded = $this === self::WITHOUT_DOWNGRADE && $scheme === self::HTTPS;

        return ($this === self::HTTPS_ONLY || $isUpgraded) ? [self::HTTPS] : [self::HTTP, self::HTTPS];
    }

    public function withoutDowngrade(): RedirectSchemes
    {
        return $this === self::HTTPS_ONLY ? $this : self::WITHOUT_DOWNGRADE;
    }
}
