<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use TinyBlocks\Http\Exceptions\RedirectTargetRefused;
use TinyBlocks\Http\Method;

final readonly class RedirectedRequest
{
    private function __construct(
        private UriFactoryInterface&StreamFactoryInterface $factory,
        private RedirectSchemes $schemes,
        private DroppedHeaders $credentials
    ) {
    }

    public static function using(
        UriFactoryInterface&StreamFactoryInterface $factory,
        RedirectSchemes $schemes,
        DroppedHeaders $credentials
    ): RedirectedRequest {
        return new RedirectedRequest(factory: $factory, schemes: $schemes, credentials: $credentials);
    }

    public function after(RequestInterface $request, Redirect $redirect): RequestInterface
    {
        $origin = UriReference::from(value: (string)$request->getUri());
        $target = $redirect->targetOf(request: $request)->resolvedAgainst(base: $origin);
        $schemes = $this->schemes->allowedFrom(scheme: $origin->scheme());
        $uri = ($target->toUriOver(factory: $this->factory, schemes: $schemes)
            ?? throw RedirectTargetRefused::for(target: $target->toString(), request: $request));
        $redirected = $target->isSameOriginAs(other: $origin)
            ? $request->withUri($uri)
            : $this->credentials->removedFrom(request: $request->withUri($uri));

        if ($redirect->turnsIntoGet(request: $request)) {
            return DroppedHeaders::content()->removedFrom(request: $redirected)
                ->withBody($this->factory->createStream())
                ->withMethod(Method::GET->value);
        }

        $redirected->getBody()->rewind();

        return $redirected;
    }
}
