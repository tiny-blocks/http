<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Headerable;
use TinyBlocks\Http\Internal\Server\Stream\StreamFactory;

final readonly class InternalResponse implements ResponseInterface
{
    private function __construct(
        private StreamInterface $body,
        private ResponseStatus $status,
        private ResponseHeaders $headers,
        private ProtocolVersion $protocolVersion,
        private ?string $customReasonPhrase
    ) {
    }

    public static function createWithBody(mixed $body, Code $code, Headerable ...$headers): ResponseInterface
    {
        return new InternalResponse(
            body: StreamFactory::fromBody(body: $body)->write(),
            status: ResponseStatus::from(value: $code->value),
            headers: ResponseHeaders::fromWithDefaultContentType(...$headers),
            protocolVersion: ProtocolVersion::HTTP_1_1,
            customReasonPhrase: null
        );
    }

    public static function createWithoutBody(Code $code, Headerable ...$headers): ResponseInterface
    {
        return new InternalResponse(
            body: StreamFactory::fromEmptyBody()->write(),
            status: ResponseStatus::from(value: $code->value),
            headers: ResponseHeaders::fromWithoutDefaultContentType(...$headers),
            protocolVersion: ProtocolVersion::HTTP_1_1,
            customReasonPhrase: null
        );
    }

    public function getBody(): StreamInterface
    {
        return $this->body;
    }

    public function withBody(StreamInterface $body): MessageInterface
    {
        return clone($this, ['body' => $body]);
    }

    public function getHeader(string $name): array
    {
        return $this->headers->getByName(name: $name);
    }

    public function hasHeader(string $name): bool
    {
        return $this->headers->hasHeader(name: $name);
    }

    public function getHeaders(): array
    {
        return $this->headers->toArray();
    }

    public function withHeader(string $name, mixed $value): MessageInterface
    {
        return clone($this, ['headers' => $this->headers->withReplaced(name: $name, value: $value)]);
    }

    public function withStatus(int $code, string $reasonPhrase = ''): ResponseInterface
    {
        return clone($this, [
            'status'             => ResponseStatus::from(value: $code),
            'customReasonPhrase' => ($reasonPhrase === '' ? null : $reasonPhrase)
        ]);
    }

    public function getHeaderLine(string $name): string
    {
        return implode(', ', $this->getHeader(name: $name));
    }

    public function getStatusCode(): int
    {
        return $this->status->value;
    }

    public function withoutHeader(string $name): MessageInterface
    {
        return clone($this, ['headers' => $this->headers->removeByName(name: $name)]);
    }

    public function getReasonPhrase(): string
    {
        return ($this->customReasonPhrase ?? $this->status->reasonPhrase());
    }

    public function withAddedHeader(string $name, mixed $value): MessageInterface
    {
        return clone($this, ['headers' => $this->headers->withAdded(name: $name, value: $value)]);
    }

    public function getProtocolVersion(): string
    {
        return $this->protocolVersion->value;
    }

    public function withProtocolVersion(string $version): MessageInterface
    {
        return clone($this, ['protocolVersion' => ProtocolVersion::fromVersion(version: $version)]);
    }
}
