<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Psr\Http\Message\StreamInterface;

final readonly class DrainedStream
{
    private function __construct(private int $bytes)
    {
    }

    public static function from(StreamInterface $stream, int $chunkSize): DrainedStream
    {
        $bytes = 0;

        while (!$stream->eof()) {
            $bytes += strlen($stream->read($chunkSize));
        }

        return new DrainedStream(bytes: $bytes);
    }

    public function bytes(): int
    {
        return $this->bytes;
    }
}
