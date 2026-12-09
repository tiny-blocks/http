<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Closure;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class ReleaseProbingClient implements ClientInterface
{
    private array $releases = [];

    public function __construct(private readonly ClientInterface $client, private readonly Closure $isReleased)
    {
    }

    public function releases(): array
    {
        return $this->releases;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->releases[] = ($this->isReleased)();

        return $this->client->sendRequest($request);
    }
}
