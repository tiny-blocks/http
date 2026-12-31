<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use SensitiveParameter;
use TinyBlocks\Http\Headerable;

final class HeaderFields
{
    private function __construct()
    {
    }

    public static function from(Headerable ...$headers): array
    {
        $given = [];

        foreach ($headers as $header) {
            foreach ($header->toArray() as $name => $value) {
                $entry = GivenHeader::from(name: (string)$name, value: $value);
                $key = $entry->key;
                $given[$key] = $entry->overriding(existing: ($given[$key] ?? null));
            }
        }

        return array_map(static fn(GivenHeader $entry): HeaderField => $entry->toField(), $given);
    }

    public static function fromArray(#[SensitiveParameter] array $entries): array
    {
        $fields = [];

        foreach ($entries as $name => $value) {
            $field = HeaderField::folded(name: (string)$name, value: $value);
            $key = $field->key;
            $fields[$key] = $field->replacing(existing: ($fields[$key] ?? null));
        }

        return $fields;
    }
}
