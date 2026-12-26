<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\RedirectTargetRefused;
use TinyBlocks\Http\Method;

final readonly class RedirectedRequest
{
    public const string LOCATION = 'Location';

    private const array FOLLOWED_STATUSES = [
        Code::MOVED_PERMANENTLY->value,
        Code::FOUND->value,
        Code::SEE_OTHER->value,
        Code::TEMPORARY_REDIRECT->value,
        Code::PERMANENT_REDIRECT->value
    ];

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

    public function after(int $status, RequestInterface $request, string $location): RequestInterface
    {
        $origin = UriReference::from(value: (string)$request->getUri());
        $target = UriReference::from(value: $location)->resolvedAgainst(base: $origin);
        $schemes = $this->schemes->allowedFrom(scheme: $origin->scheme());
        $uri = ($target->toUriOver(factory: $this->factory, schemes: $schemes)
            ?? throw RedirectTargetRefused::for(target: $target->toString(), request: $request));
        $redirected = $target->isSameOriginAs(other: $origin)
            ? $request->withUri($uri)
            : $this->credentials->removedFrom(request: $request->withUri($uri));

        $isSeeOther = $status === Code::SEE_OTHER->value && $request->getMethod() !== Method::HEAD->value;

        if ($isSeeOther) {
            return DroppedHeaders::content()->removedFrom(request: $redirected)
                ->withBody($this->factory->createStream())
                ->withMethod(Method::GET->value);
        }

        $redirected->getBody()->rewind();

        return $redirected;
    }

    public function follows(RequestInterface $request, ResponseInterface $response): bool
    {
        $status = $response->getStatusCode();
        $isFollowed = in_array($status, RedirectedRequest::FOLLOWED_STATUSES, true)
            && $response->getHeaderLine(RedirectedRequest::LOCATION) !== '';
        $isSeeOther = $status === Code::SEE_OTHER->value && $request->getMethod() !== Method::HEAD->value;

        return $isFollowed && ($isSeeOther || $request->getBody()->isSeekable());
    }
}
