<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use TinyBlocks\Http\Charset;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Headerable;

final readonly class ResponseHeaders
{
    private const string CONTENT_TYPE = 'Content-Type';

    private function __construct(private array $fields)
    {
    }

    public static function fromWithDefaultContentType(Headerable ...$headers): ResponseHeaders
    {
        $provided = ResponseHeaders::fromWithoutDefaultContentType(...$headers);

        if ($provided->hasHeader(name: ResponseHeaders::CONTENT_TYPE)) {
            return $provided;
        }

        $contentType = ContentType::applicationJson(charset: Charset::UTF_8)->toString();

        return $provided->withAdded(name: ResponseHeaders::CONTENT_TYPE, value: $contentType);
    }

    /**
     * Merges the supplied headers exactly as given, with no media type of the library's own. A response built
     * without a body has no payload to describe, and announcing one over zero bytes misleads a strict client
     * into parsing a body that was never sent.
     */
    public static function fromWithoutDefaultContentType(Headerable ...$headers): ResponseHeaders
    {
        $merged = new ResponseHeaders(fields: []);

        foreach ($headers as $header) {
            foreach ($header->toArray() as $name => $value) {
                $merged = $merged->withAdded(name: (string)$name, value: $value);
            }
        }

        return $merged;
    }

    public function toArray(): array
    {
        return array_combine(
            array_map(static fn(ResponseField $field): string => $field->name(), $this->fields),
            array_map(static fn(ResponseField $field): array => $field->values(), $this->fields)
        );
    }

    public function getByName(string $name): array
    {
        $field = ($this->fields[strtolower($name)] ?? null);

        return $field instanceof ResponseField ? $field->values() : [];
    }

    public function hasHeader(string $name): bool
    {
        return !empty($this->getByName(name: $name));
    }

    public function withAdded(string $name, string|array $value): ResponseHeaders
    {
        $added = ResponseField::from(name: $name, value: $value);
        $key = $added->key();
        $fields = $this->fields;
        $fields[$key] = $added->addedTo(existing: ($fields[$key] ?? null));

        return new ResponseHeaders(fields: $fields);
    }

    public function removeByName(string $name): ResponseHeaders
    {
        $fields = $this->fields;
        unset($fields[strtolower($name)]);

        return new ResponseHeaders(fields: $fields);
    }

    public function withReplaced(string $name, string|array $value): ResponseHeaders
    {
        $replacement = ResponseField::from(name: $name, value: $value);
        $key = $replacement->key();
        $fields = $this->fields;
        $fields[$key] = $replacement->replacing(existing: ($fields[$key] ?? null));

        return new ResponseHeaders(fields: $fields);
    }
}
