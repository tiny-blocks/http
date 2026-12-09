<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use LogicException;
use Psr\Http\Message\StreamInterface;

final class RepeatedLinesStream implements StreamInterface
{
    private int $position = 0;

    public function __construct(private readonly string $line, private readonly int $count)
    {
    }

    public function eof(): bool
    {
        return $this->position >= (strlen($this->line) * $this->count);
    }

    public function read(int $length): string
    {
        $lineSize = strlen($this->line);
        $size = min($length, (($lineSize * $this->count) - $this->position));
        $offset = ($this->position % $lineSize);
        $this->position += $size;

        return substr(str_repeat($this->line, (intdiv(($offset + $size), $lineSize) + 1)), $offset, $size);
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function close(): void
    {
    }

    public function write(string $string): int
    {
        return 0;
    }

    public function detach(): mixed
    {
        return null;
    }

    public function rewind(): void
    {
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function getContents(): string
    {
        throw new LogicException(message: 'A stream of this size is read in chunks only.');
    }

    public function getMetadata(?string $key = null): mixed
    {
        return null;
    }

    public function __toString(): string
    {
        throw new LogicException(message: 'A stream of this size is read in chunks only.');
    }
}
