<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use JsonException;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotEncodable;

enum BodyEncoding: string
{
    private const int JSON_FLAGS = (JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    case FORM = 'form';
    case JSON = 'json';

    public function encode(array $body): string
    {
        try {
            return match ($this) {
                self::FORM => http_build_query($body, '', '&'),
                self::JSON => json_encode($body, self::JSON_FLAGS)
            };
        } catch (JsonException $exception) {
            throw RequestBodyIsNotEncodable::from(exception: $exception);
        }
    }
}
