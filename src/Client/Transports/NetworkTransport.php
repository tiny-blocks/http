<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client\Transports;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;
use TinyBlocks\Http\Internal\Client\ClientDispatch;

/**
 * PSR-18-backed {@see Transport} that dispatches each request through a real HTTP client.
 *
 * Builds PSR-7 request messages using a PSR-17 factory, serializes the body as JSON,
 * and maps PSR-18 client exceptions to typed library exceptions. A library exception raised by
 * a client decorator, such as one following redirects, passes through as is. Responses are buffered by
 * default. A transport created through <code>streaming()</code> leaves every body unread.
 */
final readonly class NetworkTransport implements Transport
{
    private const int JSON_FLAGS = (JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    private function __construct(
        private RequestFactoryInterface&StreamFactoryInterface $factory,
        private ClientDispatch $dispatch,
        private ?int $maxBytes,
        private bool $isStreaming
    ) {
    }

    /**
     * Creates a NetworkTransport backed by a PSR-18 client and a PSR-17 factory.
     *
     * <p>The byte ceiling bounds how much of each response body is materialized before decoding.
     * Crossing it raises ResponseBodyTooLarge instead of letting an oversized payload exhaust
     * the process memory. The ceiling defaults to 16 MiB.</p>
     *
     * @param ClientInterface $client The PSR-18 client that performs the actual network call.
     * @param RequestFactoryInterface&StreamFactoryInterface $factory The PSR-17 factory used to build the
     *                                                                PSR-7 request and body stream.
     * @param int|null $maxBytes The byte ceiling applied to every response body, or null for the 16 MiB default.
     * @return NetworkTransport A transport that dispatches each request through the given client.
     */
    public static function with(
        ClientInterface $client,
        RequestFactoryInterface&StreamFactoryInterface $factory,
        ?int $maxBytes = null
    ): NetworkTransport {
        return new NetworkTransport(
            factory: $factory,
            dispatch: ClientDispatch::through(client: $client),
            maxBytes: $maxBytes,
            isStreaming: false
        );
    }

    /**
     * Creates a NetworkTransport whose responses stream their body instead of buffering it.
     *
     * <p>Every response is built through {@see Response::streamed()}: nothing is read until the body
     * is asked for, so a body of any size can be consumed piece by piece through
     * <code>Response::stream()</code>. The byte ceiling applies only when <code>body()</code> or
     * <code>content()</code> reads the stream whole. The PSR-18 client must itself hand the body over
     * unread (Guzzle, for example, with its <code>stream</code> option on).</p>
     *
     * @param ClientInterface $client The PSR-18 client that performs the actual network call.
     * @param RequestFactoryInterface&StreamFactoryInterface $factory The PSR-17 factory used to build the
     *                                                                PSR-7 request and body stream.
     * @param int|null $maxBytes The byte ceiling applied when a body is read whole, or null for the 16 MiB default.
     * @return NetworkTransport A transport that dispatches each request and streams each response body.
     */
    public static function streaming(
        ClientInterface $client,
        RequestFactoryInterface&StreamFactoryInterface $factory,
        ?int $maxBytes = null
    ): NetworkTransport {
        return new NetworkTransport(
            factory: $factory,
            dispatch: ClientDispatch::through(client: $client),
            maxBytes: $maxBytes,
            isStreaming: true
        );
    }

    public function send(Request $request): Response
    {
        $psrRequest = $this->factory->createRequest($request->method()->value, $request->url());
        $psrRequest = $request->headers()->applyTo(message: $psrRequest);

        $body = $request->body();

        if (!is_null($body)) {
            $encoded = json_encode($body, NetworkTransport::JSON_FLAGS);
            $psrRequest = $psrRequest->withBody($this->factory->createStream($encoded));
        }

        $psrResponse = $this->dispatch->send(request: $request, psrRequest: $psrRequest);

        return $this->isStreaming
            ? Response::streamed(response: $psrResponse, maxBytes: $this->maxBytes)
            : Response::from(response: $psrResponse, maxBytes: $this->maxBytes);
    }
}
