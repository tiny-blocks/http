<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Stream;

use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Internal\Stream\Exceptions\MissingResourceStream;
use TinyBlocks\Http\Internal\Stream\Exceptions\NonReadableStream;
use TinyBlocks\Http\Internal\Stream\Exceptions\NonSeekableStream;
use TinyBlocks\Http\Internal\Stream\Exceptions\NonWritableStream;

final class BufferedStream implements StreamInterface
{
    private const array METADATA = [
        'timed_out'    => false,
        'blocked'      => true,
        'eof'          => false,
        'wrapper_type' => 'PHP',
        'stream_type'  => 'MEMORY',
        'mode'         => 'w+b',
        'unread_bytes' => 0,
        'seekable'     => true,
        'uri'          => 'php://memory'
    ];

    private int $position = 0;

    private function __construct(private ?string $content)
    {
    }

    public static function from(string $content): BufferedStream
    {
        return new BufferedStream(content: $content);
    }

    public function eof(): bool
    {
        return $this->position >= strlen((string)$this->content);
    }

    public function read(int $length): string
    {
        if (is_null($this->content) || $length < 1) {
            throw new NonReadableStream();
        }

        $chunk = substr($this->content, $this->position, $length);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        if (is_null($this->content)) {
            throw NonSeekableStream::closed();
        }

        $origin = match ($whence) {
            SEEK_SET => 0,
            SEEK_CUR => $this->position,
            SEEK_END => strlen($this->content),
            default  => throw NonSeekableStream::toOffset(offset: $offset, whence: $whence)
        };

        if (($origin + $offset) < 0 || $offset > (PHP_INT_MAX - $origin)) {
            throw NonSeekableStream::toOffset(offset: $offset, whence: $whence);
        }

        $this->position = ($origin + $offset);
    }

    public function tell(): int
    {
        return is_null($this->content) ? throw new MissingResourceStream() : $this->position;
    }

    public function close(): void
    {
        $this->content = null;
    }

    public function write(string $string): int
    {
        if (is_null($this->content)) {
            throw new NonWritableStream();
        }

        if ($string === '') {
            return 0;
        }

        $length = strlen($string);
        $this->content = str_pad($this->content, $this->position, "\0");
        $isAppended = $this->position === strlen($this->content);

        if ($isAppended) {
            $this->content .= $string;
        }

        if (!$isAppended) {
            $this->content = substr_replace($this->content, $string, $this->position, $length);
        }

        $this->position += $length;

        return $length;
    }

    public function detach(): mixed
    {
        if (is_null($this->content)) {
            return null;
        }

        $resource = fopen('php://memory', 'wb+');
        fwrite($resource, $this->content);
        fseek($resource, $this->position);
        $this->content = null;

        return $resource;
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function getSize(): ?int
    {
        return is_null($this->content) ? null : strlen($this->content);
    }

    public function isReadable(): bool
    {
        return !is_null($this->content);
    }

    public function isSeekable(): bool
    {
        return !is_null($this->content);
    }

    public function isWritable(): bool
    {
        return !is_null($this->content);
    }

    public function getContents(): string
    {
        if (is_null($this->content)) {
            throw new NonReadableStream();
        }

        $contents = substr($this->content, $this->position);
        $this->position += strlen($contents);

        return $contents;
    }

    public function getMetadata(?string $key = null): mixed
    {
        $metadata = is_null($this->content) ? [] : [...BufferedStream::METADATA, 'eof' => $this->eof()];

        return is_null($key) ? $metadata : ($metadata[$key] ?? null);
    }

    public function __toString(): string
    {
        if ($this->isSeekable()) {
            $this->rewind();
        }

        return $this->getContents();
    }
}
