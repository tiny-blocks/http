<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use JsonException;
use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Internal\Encoding\JsonDocument;
use TinyBlocks\Http\Internal\Encoding\ObjectForm;
use TinyBlocks\Http\Internal\Stream\BufferedStream;

final class DecodedContent implements ResponseContent
{
    private const int JSON_FLAGS = (
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
    );

    private ?Body $decoded = null;

    private function __construct(private readonly ?array $body)
    {
    }

    public static function from(?array $body): DecodedContent
    {
        return new DecodedContent(body: $body);
    }

    public function body(): Body
    {
        return $this->decoded ??= Body::fromArray(data: ($this->body ?? []));
    }

    public function close(): void
    {
    }

    public function stream(): StreamInterface
    {
        return BufferedStream::from(content: $this->content());
    }

    public function content(): string
    {
        if (is_null($this->body)) {
            return '';
        }

        try {
            return JsonDocument::from(
                flags: DecodedContent::JSON_FLAGS,
                value: $this->body,
                objectForm: ObjectForm::RESPONSE
            )->toString();
        } catch (JsonException $exception) {
            throw ResponseBodyIsNotEncodable::from(exception: $exception);
        }
    }

    public function bodyOrFail(): Body
    {
        return $this->body();
    }
}
