<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

enum FormEncoding: string
{
    private const string NUL_BYTE = "\0";
    private const string ENCODED_NUL_BYTE = '%00';

    case MULTIPART = 'multipart/form-data';
    case URL_ENCODED = 'application/x-www-form-urlencoded';

    public static function isNamedIn(string $line): bool
    {
        $contentType = strtolower($line);

        return array_any(
            FormEncoding::cases(),
            static fn(FormEncoding $encoding): bool => str_contains($contentType, $encoding->value)
        );
    }

    public static function tryFromHeader(string $line): ?FormEncoding
    {
        return FormEncoding::tryFrom(strtolower(trim(strstr($line, ';', true) ?: $line)));
    }

    public function decode(string $content): array
    {
        if ($this === FormEncoding::MULTIPART) {
            return [];
        }

        parse_str(str_replace(self::NUL_BYTE, self::ENCODED_NUL_BYTE, $content), $fields);

        return $fields;
    }
}
