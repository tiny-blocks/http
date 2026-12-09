<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Exceptions\RedirectLimitExceeded;

final readonly class RedirectingClient implements ClientInterface
{
    public function __construct(
        private ClientInterface $client,
        private int $maxHops,
        private RedirectedRequest $redirected
    ) {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $current = $request;
        $response = $this->client->sendRequest($current);

        for ($hop = 1; $this->redirected->follows(request: $current, response: $response); $hop++) {
            $status = $response->getStatusCode();
            $location = $response->getHeaderLine(RedirectedRequest::LOCATION);
            unset($response);

            if ($hop > $this->maxHops) {
                throw RedirectLimitExceeded::after(maxHops: $this->maxHops, request: $current);
            }

            $current = $this->redirected->after(status: $status, request: $current, location: $location);
            $response = $this->client->sendRequest($current);
        }

        return $response;
    }
}
