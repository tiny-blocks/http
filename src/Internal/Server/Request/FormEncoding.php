<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

enum FormEncoding: string
{
    case MULTIPART = 'multipart/form-data';
    case URL_ENCODED = 'application/x-www-form-urlencoded';

    public static function tryFromHeader(string $line): ?FormEncoding
    {
        return FormEncoding::tryFrom(strtolower(trim(strstr($line, ';', true) ?: $line)));
    }

    public function decode(string $content): array
    {
        if ($this === FormEncoding::MULTIPART) {
            return [];
        }

        parse_str($content, $fields);

        return $fields;
    }
}
