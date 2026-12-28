<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;

final readonly class NodePort
{
    private function __construct(private string $suffix)
    {
    }

    public static function from(#[SensitiveParameter] string $suffix): NodePort
    {
        $number = substr($suffix, 1);

        if (is_numeric($number) && ($number < 1 || $number > 65535)) {
            throw ForwardedIsInvalid::node();
        }

        return new NodePort(suffix: $suffix);
    }

    public function toString(): string
    {
        return $this->suffix;
    }

    public function toInteger(): ?int
    {
        $number = substr($this->suffix, 1);

        return is_numeric($number) ? (int)$number : null;
    }
}
