<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use JsonException;

final readonly class JsonPayload
{
    private const int FLAGS = (JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);

    private const int MAX_DEPTH = 64;

    private function __construct(private ?array $data, private ?JsonException $failure)
    {
    }

    public static function from(string $content): JsonPayload
    {
        if ($content === '') {
            return new JsonPayload(data: [], failure: null);
        }

        try {
            $decoded = json_decode($content, true, JsonPayload::MAX_DEPTH, JsonPayload::FLAGS);
        } catch (JsonException $exception) {
            return new JsonPayload(data: null, failure: $exception);
        }

        return new JsonPayload(data: is_array($decoded) ? $decoded : null, failure: null);
    }

    public static function fromFields(array $fields): JsonPayload
    {
        return new JsonPayload(data: $fields, failure: null);
    }

    public function failure(): ?JsonException
    {
        return $this->failure;
    }

    public function toArray(): array
    {
        return ($this->data ?? []);
    }

    public function isDecoded(): bool
    {
        return !is_null($this->data);
    }
}
