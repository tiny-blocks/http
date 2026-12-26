<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Stream;

use JsonException;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Mapper\Exceptions\UnmappableSource;
use TinyBlocks\Mapper\Serializable;

final readonly class JsonBody
{
    /**
     * Accented text and paths are written as themselves, because the body is read by people as often as by
     * parsers, and escaping them only grows the payload. Invalid UTF-8 is replaced, so that one bad byte does
     * not lose the whole body.
     */
    private const int FLAGS = (
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE
    );

    private function __construct(private string $value)
    {
    }

    public static function from(mixed $body): JsonBody
    {
        try {
            return new JsonBody(value: json_encode($body, JsonBody::FLAGS));
        } catch (JsonException $exception) {
            throw ResponseBodyIsNotEncodable::from(exception: $exception);
        }
    }

    public static function fromSerializable(Serializable $body): JsonBody
    {
        try {
            return new JsonBody(value: $body->toJson());
        } catch (UnmappableSource) {
            return JsonBody::from(body: $body->toArray());
        }
    }

    public function toString(): string
    {
        return $this->value;
    }
}
