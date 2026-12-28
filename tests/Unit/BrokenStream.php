<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

final class BrokenStream implements StreamInterface
{
    private int $reads = 0;

    private int $closings = 0;

    private bool $detached = false;

    public function __construct(private readonly RuntimeException $failure, private readonly string $payload)
    {
    }

    public function eof(): bool
    {
        return false;
    }

    public function read(int $length): string
    {
        $this->reads++;

        return $this->reads === 1 ? substr($this->payload, 0, $length) : throw $this->failure;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
    }

    public function tell(): int
    {
        return 0;
    }

    public function close(): void
    {
        $this->closings++;
    }

    public function write(string $string): int
    {
        return 0;
    }

    public function detach(): mixed
    {
        $this->detached = true;

        return null;
    }

    public function rewind(): void
    {
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function closings(): int
    {
        return $this->closings;
    }

    public function isReadable(): bool
    {
        return !$this->detached && $this->closings === 0;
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
        throw $this->failure;
    }

    public function getMetadata(?string $key = null): mixed
    {
        return null;
    }

    public function __toString(): string
    {
        throw $this->failure;
    }
}
