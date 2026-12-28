<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use SensitiveParameter;

final readonly class GivenHeader
{
    private const string SET_COOKIE = 'set-cookie';

    private function __construct(
        public string $key,
        private string $name,
        #[SensitiveParameter] private mixed $value
    ) {
    }

    public static function from(string $name, #[SensitiveParameter] mixed $value): GivenHeader
    {
        return new GivenHeader(key: strtolower($name), name: $name, value: $value);
    }

    public function toField(): HeaderField
    {
        return HeaderField::folded(name: $this->name, value: $this->value);
    }

    public function overriding(?GivenHeader $existing): GivenHeader
    {
        if (is_null($existing)) {
            return $this;
        }

        $lines = static fn(mixed $value): array => is_array($value) ? array_values($value) : [$value];
        $isSetCookie = $this->key === GivenHeader::SET_COOKIE;

        return new GivenHeader(
            key: $this->key,
            name: $existing->name,
            value: $isSetCookie ? [...$lines($existing->value), ...$lines($this->value)] : $this->value
        );
    }
}
