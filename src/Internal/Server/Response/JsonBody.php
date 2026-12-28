<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use JsonException;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Internal\Encoding\JsonDocument;
use TinyBlocks\Http\Internal\Encoding\ObjectForm;
use TinyBlocks\Mapper\Exceptions\UnmappableSource;
use TinyBlocks\Mapper\Serializable;

final readonly class JsonBody
{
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
            $document = JsonDocument::from(flags: JsonBody::FLAGS, value: $body, objectForm: ObjectForm::RESPONSE);
        } catch (JsonException $exception) {
            throw ResponseBodyIsNotEncodable::from(exception: $exception);
        }

        return new JsonBody(value: $document->toString());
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
