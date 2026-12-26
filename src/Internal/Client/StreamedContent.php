<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseStreamIsClosed;
use TinyBlocks\Http\Exceptions\ResponseStreamIsConsumed;
use TinyBlocks\Http\Internal\BoundedContent;

final class StreamedContent implements ResponseContent
{
    private bool $isClosed = false;

    private ?string $content = null;

    private ?BufferedContent $buffered = null;

    private function __construct(private readonly StreamInterface $stream, private readonly ?int $maxBytes)
    {
    }

    public static function from(StreamInterface $stream, ?int $maxBytes): StreamedContent
    {
        return new StreamedContent(stream: $stream, maxBytes: $maxBytes);
    }

    public function body(): Body
    {
        $this->buffered ??= BufferedContent::fromContent(content: $this->content());

        return $this->buffered->body();
    }

    public function close(): void
    {
        $this->isClosed = true;
        $this->stream->close();
    }

    public function stream(): StreamInterface
    {
        if (!is_null($this->content)) {
            throw ResponseStreamIsConsumed::create();
        }

        if ($this->isClosed) {
            throw ResponseStreamIsClosed::create();
        }

        return $this->stream;
    }

    public function content(): string
    {
        if (!is_null($this->content)) {
            return $this->content;
        }

        $stream = $this->stream();

        try {
            $this->content = BoundedContent::from(stream: $stream, maxBytes: $this->maxBytes)->toString();
        } finally {
            $this->close();
        }

        return $this->content;
    }

    public function bodyOrFail(): Body
    {
        $this->buffered ??= BufferedContent::fromContent(content: $this->content());

        return $this->buffered->bodyOrFail();
    }
}
