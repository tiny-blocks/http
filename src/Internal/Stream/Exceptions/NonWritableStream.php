<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Stream\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Exceptions\HttpFailure;

final class NonWritableStream extends RuntimeException implements HttpFailure
{
    private const string REASON = 'Stream is not writable.';

    public function __construct()
    {
        parent::__construct(message: NonWritableStream::REASON);
    }
}
