<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

final class LenientScalar
{
    private function __construct()
    {
    }

    public static function toText(mixed $value): string
    {
        if (is_float($value) && is_finite($value)) {
            $template = '%.*H';

            return sprintf($template, -1, $value);
        }

        return is_scalar($value) ? (string)$value : '';
    }

    public static function toInteger(mixed $value): int
    {
        if (!is_scalar($value)) {
            return 0;
        }

        $exact = filter_var($value, FILTER_VALIDATE_INT);

        return match (true) {
            is_int($exact)                   => $exact,
            abs((float)$value) < PHP_INT_MAX => (int)$value,
            default                          => (ExactScalar::toInteger(value: $value) ?? 0)
        };
    }
}
