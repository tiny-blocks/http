<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use InvalidArgumentException;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Exceptions\HttpRequestInvalid;

final readonly class RequestMessages
{
    private function __construct(private RequestFactoryInterface&StreamFactoryInterface $factory)
    {
    }

    public static function builtBy(RequestFactoryInterface&StreamFactoryInterface $factory): RequestMessages
    {
        return new RequestMessages(factory: $factory);
    }

    public function from(Request $request): RequestInterface
    {
        try {
            $created = $this->factory->createRequest($request->method()->value, $request->url());
        } catch (InvalidArgumentException $exception) {
            throw HttpRequestInvalid::from(
                url: $request->url(),
                method: $request->method(),
                reason: $exception->getMessage(),
                previous: $exception
            );
        }

        $message = $request->headers()->applyTo(message: $created);
        $body = $request->encodedBody();

        return is_null($body) ? $message : $message->withBody($this->factory->createStream($body));
    }
}
