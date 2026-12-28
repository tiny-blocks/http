<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use SensitiveParameter;
use TinyBlocks\Http\Charset;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Headerable;
use TinyBlocks\Http\Internal\HeaderField;

final readonly class ResponseHeaders
{
    private const string CONTENT_TYPE = 'Content-Type';

    private function __construct(private array $fields)
    {
    }

    public static function from(Headerable ...$headers): ResponseHeaders
    {
        $fields = [];

        foreach ($headers as $header) {
            foreach ($header->toArray() as $name => $value) {
                $field = HeaderField::from(name: (string)$name, value: $value)->forResponse();
                $key = $field->key;
                $fields[$key] = $field->joining(existing: ($fields[$key] ?? null));
            }
        }

        return new ResponseHeaders(fields: $fields);
    }

    public function toArray(): array
    {
        return array_filter(array_column($this->fields, 'lines', 'name'));
    }

    public function getByName(string $name): array
    {
        $field = ($this->fields[strtolower($name)] ?? null);

        return $field instanceof HeaderField ? $field->lines : [];
    }

    public function hasHeader(string $name): bool
    {
        return !empty($this->getByName(name: $name));
    }

    public function withAdded(string $name, #[SensitiveParameter] mixed $value): ResponseHeaders
    {
        $added = HeaderField::from(name: $name, value: $value)->forResponse();
        $key = $added->key;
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

    public function withReplaced(string $name, #[SensitiveParameter] mixed $value): ResponseHeaders
    {
        $replacement = HeaderField::from(name: $name, value: $value)->forResponse();
        $key = $replacement->key;
        $fields = $this->fields;
        $fields[$key] = $replacement->replacing(existing: ($fields[$key] ?? null));

        return new ResponseHeaders(fields: $fields);
    }

    public function withDefaultContentType(): ResponseHeaders
    {
        if ($this->hasHeader(name: ResponseHeaders::CONTENT_TYPE)) {
            return $this;
        }

        $contentType = ContentType::applicationJson(charset: Charset::UTF_8)->toString();

        return $this->withAdded(name: ResponseHeaders::CONTENT_TYPE, value: $contentType);
    }
}
