<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Resilience;

use GuzzleHttp\Exception\ResponseTransferException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Exceptions\ResponseInterrupted;

/**
 * PSR-18 decorator over a Guzzle client that reports a response lost midway as a network failure.
 *
 * <p>Guzzle 8 raises a request failure when the connection drops or times out after the response headers
 * arrived, and {@see RetryingClient} retries only network failures. Decorate the Guzzle client with this
 * type before handing it to {@see RetryingClient} to have those attempts retried as well. The network failure
 * raised is {@see ResponseInterrupted}, which NetworkTransport maps to <code>HttpNetworkFailed</code>.</p>
 *
 * <p>An interrupted response whose status is not worth a retry, such as a 404, keeps its original failure.
 * Every other failure propagates unchanged, so any PSR-18 client can be decorated.</p>
 *
 * <p>The headers had arrived, so the server may have processed the request. Decorate only a client whose
 * requests are safe to repeat.</p>
 */
final readonly class InterruptionDetectingClient implements ClientInterface
{
    private function __construct(private ClientInterface $client)
    {
    }

    /**
     * Creates an InterruptionDetectingClient from the client that performs the call.
     *
     * @param ClientInterface $client The underlying client to delegate sends to.
     * @return InterruptionDetectingClient The created instance.
     */
    public static function from(ClientInterface $client): InterruptionDetectingClient
    {
        return new InterruptionDetectingClient(client: $client);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        try {
            return $this->client->sendRequest($request);
        } catch (ResponseTransferException $exception) {
            $outcome = AttemptOutcome::fromStatusCode(statusCode: $exception->getResponse()->getStatusCode());

            throw $outcome?->isRetryable() === false
                ? $exception
                : ResponseInterrupted::from(request: $request, exception: $exception);
        }
    }
}
