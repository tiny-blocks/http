<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Internal\BoundedContent;
use TinyBlocks\Http\Internal\JsonPayload;
use TinyBlocks\Http\Internal\Server\Stream\StreamFactory;

final class BufferedContent implements ResponseContent
{
    private ?Body $body = null;

    private function __construct(private readonly ?StreamInterface $stream, private readonly string $content)
    {
    }

    public static function fromStream(StreamInterface $stream, ?int $maxBytes): BufferedContent
    {
        try {
            $content = BoundedContent::from(stream: $stream, maxBytes: $maxBytes);
        } catch (ResponseBodyTooLarge $exception) {
            $stream->close();

            throw $exception;
        }

        return new BufferedContent(stream: $stream, content: $content->toString());
    }

    public static function fromContent(string $content): BufferedContent
    {
        return new BufferedContent(stream: null, content: $content);
    }

    public function body(): Body
    {
        return $this->body ??= Body::fromArray(data: JsonPayload::from(content: $this->content)->toArray());
    }

    public function close(): void
    {
        $this->stream?->close();
    }

    public function stream(): StreamInterface
    {
        return StreamFactory::fromBody(body: $this->content)->write();
    }

    public function content(): string
    {
        return $this->content;
    }
}
