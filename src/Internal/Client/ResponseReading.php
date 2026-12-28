<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Response;

enum ResponseReading: string
{
    case BUFFERED = 'buffered';
    case STREAMED = 'streamed';

    public function read(?int $maxBytes, ResponseInterface $response): Response
    {
        return match ($this) {
            self::BUFFERED => Response::from(response: $response, maxBytes: $maxBytes),
            self::STREAMED => Response::streamed(response: $response, maxBytes: $maxBytes)
        };
    }
}
