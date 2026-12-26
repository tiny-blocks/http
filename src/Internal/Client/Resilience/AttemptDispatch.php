<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Client\Resilience\RetryAfter;

final readonly class AttemptDispatch
{
    public function __construct(private ClientInterface $client, private ?RetryAfter $retryAfter)
    {
    }

    public function send(RequestInterface $request): Attempt
    {
        try {
            return new AnsweredAttempt(
                response: $this->client->sendRequest($request),
                retryAfter: $this->retryAfter
            );
        } catch (NetworkExceptionInterface $exception) {
            return new InterruptedAttempt(failure: $exception);
        }
    }
}
