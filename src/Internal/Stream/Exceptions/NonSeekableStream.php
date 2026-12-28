<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Stream\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Exceptions\HttpException;

final class NonSeekableStream extends RuntimeException implements HttpException
{
    private const string CLOSED_REASON = 'Stream is not seekable.';
    private const string POSITION_TEMPLATE = 'Stream is not seekable to offset %d with whence %d.';

    private function __construct(string $reason)
    {
        parent::__construct(message: $reason);
    }

    public static function closed(): NonSeekableStream
    {
        return new NonSeekableStream(reason: NonSeekableStream::CLOSED_REASON);
    }

    public static function toOffset(int $offset, int $whence): NonSeekableStream
    {
        $template = NonSeekableStream::POSITION_TEMPLATE;

        return new NonSeekableStream(reason: sprintf($template, $offset, $whence));
    }
}
