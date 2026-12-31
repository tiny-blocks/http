<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use JsonException;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotEncodable;
use TinyBlocks\Http\Internal\Encoding\JsonDocument;
use TinyBlocks\Http\Internal\Encoding\ObjectForm;
use TinyBlocks\Http\Internal\Encoding\Resolution;

enum BodyEncoding: string
{
    private const int JSON_FLAGS = (JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    case FORM = 'form';
    case JSON = 'json';
    case OBJECT = 'object';

    public function encode(array $body): string
    {
        if ($this === self::FORM) {
            return http_build_query(
                Resolution::through(objectForm: ObjectForm::FIELD)->resolveFields(fields: $body),
                '',
                '&'
            );
        }

        try {
            return JsonDocument::from(
                flags: self::JSON_FLAGS,
                value: $this === self::OBJECT ? (object)$body : $body,
                objectForm: ObjectForm::REQUEST
            )->toString();
        } catch (JsonException $exception) {
            throw RequestBodyIsNotEncodable::from(exception: $exception);
        }
    }
}
