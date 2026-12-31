<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;

enum ResponseReading: string
{
    case BUFFERED = 'buffered';
    case STREAMED = 'streamed';

    public function read(Request $request, ?int $maxBytes, ResponseInterface $response): Response
    {
        try {
            return match ($this) {
                self::BUFFERED => Response::from(response: $response, maxBytes: $maxBytes),
                self::STREAMED => Response::streamed(response: $response, maxBytes: $maxBytes)
            };
        } catch (ResponseBodyIsIncomplete $exception) {
            throw HttpNetworkFailed::from(
                url: $request->url(),
                method: $request->method(),
                reason: $exception->getMessage(),
                previous: $exception
            );
        }
    }
}
