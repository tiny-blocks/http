<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Stream;

use BackedEnum;
use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Exceptions\BodyTypeIsUnsupported;
use TinyBlocks\Mapper\Serializable;
use UnitEnum;

final readonly class StreamFactory
{
    private function __construct(private string $body)
    {
    }

    public static function fromBody(mixed $body): StreamFactory
    {
        $dataToWrite = match (true) {
            $body instanceof Serializable       => JsonBody::fromSerializable(body: $body)->toString(),
            $body instanceof BackedEnum         => JsonBody::from(body: $body->value)->toString(),
            $body instanceof UnitEnum           => $body->name,
            is_object($body)                    => throw BodyTypeIsUnsupported::for(class: $body::class),
            is_string($body)                    => $body,
            is_scalar($body) || is_array($body) => JsonBody::from(body: $body)->toString(),
            default                             => ''
        };

        return new StreamFactory(body: $dataToWrite);
    }

    public static function fromStream(StreamInterface $stream): StreamFactory
    {
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $body = $stream->getContents();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return new StreamFactory(body: $body);
    }

    public static function fromEmptyBody(): StreamFactory
    {
        return new StreamFactory(body: '');
    }

    public function write(): StreamInterface
    {
        $resource = fopen('php://memory', 'wb+');
        $stream = Stream::from(resource: $resource);

        $stream->write($this->body);
        $stream->rewind();

        return $stream;
    }

    public function content(): string
    {
        return $this->body;
    }

    public function isEmptyContent(): bool
    {
        return $this->body === '';
    }
}
