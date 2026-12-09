<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class BodyReadingClient implements ClientInterface
{
    private array $bodies = [];
    private array $responses = [];

    public function bodies(): array
    {
        return $this->bodies;
    }

    public function answers(ResponseInterface ...$responses): void
    {
        $this->responses = $responses;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->bodies[] = $request->getBody()->getContents();

        return array_shift($this->responses);
    }
}
