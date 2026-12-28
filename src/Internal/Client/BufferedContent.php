<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Internal\Stream\BufferedStream;
use TinyBlocks\Http\Internal\Stream\StreamContent;

final class BufferedContent implements ResponseContent
{
    private ?JsonReading $reading = null;

    private function __construct(private readonly ?StreamInterface $stream, private readonly string $content)
    {
    }

    public static function fromStream(StreamInterface $stream, ?int $maxBytes): BufferedContent
    {
        try {
            $content = StreamContent::of(stream: $stream)->upTo(maxBytes: $maxBytes);
        } catch (ResponseBodyTooLarge $exception) {
            $stream->close();

            throw $exception;
        }

        return new BufferedContent(stream: $stream, content: $content);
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
        return BufferedStream::from(content: $this->content);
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
