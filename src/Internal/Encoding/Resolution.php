<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Encoding;

use Throwable;

final readonly class Resolution
{
    private function __construct(private ResolvedArrays $arrays, private ResolvedObjects $objects)
    {
    }

    public static function through(ObjectForm $objectForm): Resolution
    {
        return new Resolution(arrays: new ResolvedArrays(), objects: ResolvedObjects::through(objectForm: $objectForm));
    }

    public function resolve(mixed $value): mixed
    {
        return match (true) {
            is_object($value)                                  => $this->objects->resolve(
                subject: $value,
                resolution: $this
            ),
            is_array($value) && $this->arrays->isWithinDepth() => $this->arrays->resolve(
                elements: $value,
                resolution: $this
            ),
            default                                            => $value
        };
    }

    public function completed(string $json, int $flags, mixed $value): string
    {
        $resolved = $this->resolve(value: $value);

        try {
            return $resolved === $value ? $json : json_encode($resolved, ($flags | JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            return $json;
        }
    }

    public function resolveFields(array $fields): array
    {
        return $this->arrays->resolve(elements: $fields, resolution: $this);
    }
}
