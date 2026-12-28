<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Encoding;

use JsonException;

final readonly class JsonDocument
{
    private const string EMPTY_OBJECT = '{}';

    private function __construct(private string $value)
    {
    }

    public static function from(int $flags, mixed $value, ObjectForm $objectForm): JsonDocument
    {
        try {
            $json = json_encode($value, $flags);
        } catch (JsonException $exception) {
            if ($exception->getCode() !== JSON_ERROR_NON_BACKED_ENUM) {
                throw $exception;
            }

            $resolved = Resolution::through(objectForm: $objectForm)->resolve(value: $value);

            return new JsonDocument(value: json_encode($resolved, $flags));
        }

        return new JsonDocument(
            value: str_contains($json, JsonDocument::EMPTY_OBJECT)
                ? Resolution::through(objectForm: $objectForm)->completed(json: $json, flags: $flags, value: $value)
                : $json
        );
    }

    public function toString(): string
    {
        return $this->value;
    }
}
