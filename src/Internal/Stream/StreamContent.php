<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Stream;

use Psr\Http\Message\StreamInterface;
use RuntimeException;
use TinyBlocks\Http\Exceptions\HttpFailure;
use TinyBlocks\Http\Exceptions\RequestBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;
use TinyBlocks\Http\Exceptions\ResponseStreamIsClosed;

final readonly class StreamContent
{
    private const int DEFAULT_MAX_BYTES = (16 * 1024 * 1024);

    private const int BYTES_PER_READ_CHUNK = 65536;

    private function __construct(private StreamInterface $stream)
    {
    }

    public static function of(StreamInterface $stream): StreamContent
    {
        return new StreamContent(stream: $stream);
    }

    public function upTo(?int $maxBytes): string
    {
        $ceiling = max(0, ($maxBytes ?? StreamContent::DEFAULT_MAX_BYTES));
        $content = '';

        try {
            $this->rewind();

            do {
                $allowance = ($ceiling - strlen($content));
                $chunk = $this->stream->read((min((StreamContent::BYTES_PER_READ_CHUNK - 1), $allowance) + 1));
                $content .= $chunk;
            } while ($chunk !== '' && strlen($content) <= $ceiling);

            $this->rewind();
        } catch (RuntimeException $exception) {
            throw match (true) {
                !$this->stream->isReadable()        => ResponseStreamIsClosed::create(),
                $exception instanceof HttpFailure => $exception,
                default                             => ResponseBodyIsIncomplete::from(exception: $exception)
            };
        }

        return strlen($content) > $ceiling ? throw ResponseBodyTooLarge::of(maxBytes: $ceiling) : $content;
    }

    public function whole(): string
    {
        try {
            $this->rewind();
            $content = $this->stream->getContents();
            $this->rewind();
        } catch (RuntimeException $exception) {
            throw RequestBodyIsIncomplete::from(exception: $exception);
        }

        return $content;
    }

    public function rewind(): void
    {
        if ($this->stream->isSeekable()) {
            $this->stream->rewind();
        }
    }
}
