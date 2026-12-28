<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use TinyBlocks\Http\Exceptions\ProtocolVersionIsUnsupported;

enum ProtocolVersion: string
{
    case HTTP_1_0 = '1.0';
    case HTTP_1_1 = '1.1';
    case HTTP_2 = '2';
    case HTTP_3 = '3';

    public static function fromVersion(string $version): ProtocolVersion
    {
        return match (true) {
            $version === self::HTTP_1_0->value            => self::HTTP_1_0,
            preg_match('/^1\.\d$/D', $version) === 1      => self::HTTP_1_1,
            preg_match('/^2(?:\.\d)?$/D', $version) === 1 => self::HTTP_2,
            preg_match('/^3(?:\.\d)?$/D', $version) === 1 => self::HTTP_3,
            default                                       => throw ProtocolVersionIsUnsupported::for(version: $version)
        };
    }
}
