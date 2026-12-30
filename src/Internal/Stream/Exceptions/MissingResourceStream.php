<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Stream\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Exceptions\HttpFailure;

final class MissingResourceStream extends RuntimeException implements HttpFailure
{
    private const string REASON = 'No resource available.';

    public function __construct()
    {
        parent::__construct(message: MissingResourceStream::REASON);
    }
}
