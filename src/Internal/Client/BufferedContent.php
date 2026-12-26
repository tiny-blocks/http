<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Internal\BoundedContent;
use TinyBlocks\Http\Internal\Server\Stream\StreamFactory;

final class BufferedContent implements ResponseContent
{
    private ?JsonReading $reading = null;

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
        $this->reading ??= JsonReading::from(content: $this->content);

        return $this->reading->body();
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

    public function bodyOrFail(): Body
    {
        $this->reading ??= JsonReading::from(content: $this->content);

        return $this->reading->bodyOrFail();
    }
}
