<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

final class Origin
{
    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    private function __construct()
    {
    }

    public static function of(?string $scheme, ?string $authority): string
    {
        $lowerScheme = strtolower(($scheme ?? ''));
        $lowerAuthority = strtolower(($authority ?? ''));
        $template = ':%s';
        $defaultPort = sprintf($template, (Origin::DEFAULT_PORTS[$lowerScheme] ?? ''));
        $host = str_ends_with($lowerAuthority, $defaultPort)
            ? substr($lowerAuthority, 0, -strlen($defaultPort))
            : $lowerAuthority;
        $template = '%s://%s';

        return sprintf($template, $lowerScheme, $host);
    }
}
