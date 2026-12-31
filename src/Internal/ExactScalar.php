<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

final class ExactScalar
{
    private function __construct()
    {
    }

    public static function toFloat(mixed $value): ?float
    {
        $number = is_string($value) ? filter_var($value, FILTER_VALIDATE_FLOAT) : $value;

        return (is_int($number) || is_float($number)) && is_finite($number) ? $number : null;
    }

    public static function toBoolean(mixed $value): ?bool
    {
        $isWritten = is_int($value) || (is_string($value) && trim($value) !== '');

        return match (true) {
            is_bool($value) => $value,
            $isWritten      => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            default         => null
        };
    }

    public static function toInteger(mixed $value): ?int
    {
        $number = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : $value;
        $isWhole = is_float($number) && fmod($number, 1.0) === 0.0;

        return match (true) {
            is_int($number)                                             => $number,
            $isWhole && $number >= PHP_INT_MIN && $number < PHP_INT_MAX => (int)$number,
            default                                                     => null
        };
    }
}
