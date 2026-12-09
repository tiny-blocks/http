<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Exceptions\ResponseBodyTooLarge;

final readonly class BoundedContent
{
    private const int DEFAULT_MAX_BYTES = (16 * 1024 * 1024);

    private const int BYTES_PER_READ_CHUNK = 65536;

    private function __construct(private string $value)
    {
    }

    public static function from(StreamInterface $stream, ?int $maxBytes): BoundedContent
    {
        $ceiling = ($maxBytes ?? BoundedContent::DEFAULT_MAX_BYTES);

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $content = BoundedContent::readUpTo(limit: ($ceiling + 1), stream: $stream);

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        if (strlen($content) > $ceiling) {
            throw ResponseBodyTooLarge::of(maxBytes: $ceiling);
        }

        return new BoundedContent(value: $content);
    }

    private static function readUpTo(int $limit, StreamInterface $stream): string
    {
        $content = '';

        while (strlen($content) < $limit) {
            $chunk = $stream->read(min(BoundedContent::BYTES_PER_READ_CHUNK, ($limit - strlen($content))));

            if ($chunk === '') {
                return $content;
            }

            $content .= $chunk;
        }

        return $content;
    }

    public function toString(): string
    {
        return $this->value;
    }
}
