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
        $redirect = Redirect::from(response: $response);

        for ($hop = 1; $redirect->isFollowedBy(request: $current); $hop++) {
            unset($response);

            if ($hop > $this->maxHops) {
                throw RedirectLimitExceeded::after(maxHops: $this->maxHops, request: $current);
            }

            $current = $this->redirected->after(request: $current, redirect: $redirect);
            $response = $this->client->sendRequest($current);
            $redirect = Redirect::from(response: $response);
        }

        return $response;
    }
}
