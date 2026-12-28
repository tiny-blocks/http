<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;

final readonly class Host
{
    private const string PATTERN = '/^(?:\[[\da-f:.]+\]|(?:[\w\-.~!$&\'()*+,;=]|%[\da-f]{2})+)(?::\d{1,5})?$/iD';

    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] string $value): Host
    {
        if (preg_match(Host::PATTERN, $value) !== 1) {
            throw ForwardedIsInvalid::host();
        }

        return new Host(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
