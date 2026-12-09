<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;
use TinyBlocks\Http\Exceptions\HttpRequestFailed;
use TinyBlocks\Http\Exceptions\HttpRequestInvalid;
use TinyBlocks\Http\Exceptions\RedirectLimitExceeded;
use TinyBlocks\Http\Exceptions\RedirectTargetRefused;

final readonly class ClientDispatch
{
    private function __construct(private ClientInterface $client)
    {
    }

    public static function through(ClientInterface $client): ClientDispatch
    {
        return new ClientDispatch(client: $client);
    }

    public function send(Request $request, RequestInterface $psrRequest): ResponseInterface
    {
        try {
            return $this->client->sendRequest($psrRequest);
        } catch (RedirectLimitExceeded | RedirectTargetRefused $exception) {
            throw $exception;
        } catch (NetworkExceptionInterface $exception) {
            throw HttpNetworkFailed::fromClientException(request: $request, exception: $exception);
        } catch (RequestExceptionInterface $exception) {
            throw HttpRequestInvalid::fromClientException(request: $request, exception: $exception);
        } catch (ClientExceptionInterface $exception) {
            throw HttpRequestFailed::fromClientException(request: $request, exception: $exception);
        }
    }
}
