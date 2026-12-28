<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\RedirectTargetRefused;
use TinyBlocks\Http\Method;

final readonly class Redirect
{
    private const string LOCATION = 'Location';

    private const array FOLLOWED_STATUSES = [
        Code::MOVED_PERMANENTLY->value,
        Code::FOUND->value,
        Code::SEE_OTHER->value,
        Code::TEMPORARY_REDIRECT->value,
        Code::PERMANENT_REDIRECT->value
    ];

    private function __construct(private int $status, private array $locations)
    {
    }

    public static function from(ResponseInterface $response): Redirect
    {
        return new Redirect(
            status: $response->getStatusCode(),
            locations: array_unique($response->getHeader(Redirect::LOCATION))
        );
    }

    public function targetOf(RequestInterface $request): UriReference
    {
        return count($this->locations) === 1
            ? UriReference::from(value: implode('', $this->locations))
            : throw RedirectTargetRefused::ambiguous(request: $request);
    }

    public function isFollowedBy(RequestInterface $request): bool
    {
        return in_array($this->status, Redirect::FOLLOWED_STATUSES, true)
            && implode('', $this->locations) !== ''
            && ($this->turnsIntoGet(request: $request) || $request->getBody()->isSeekable());
    }

    public function turnsIntoGet(RequestInterface $request): bool
    {
        return $this->status === Code::SEE_OTHER->value && $request->getMethod() !== Method::HEAD->value;
    }
}
