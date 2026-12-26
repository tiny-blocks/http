<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Internal\HeaderName;

final readonly class DroppedHeaders
{
    private const array CONTENT = [
        'Content-Type',
        'Content-Length',
        'Content-Encoding',
        'Content-Language',
        'Content-Location',
        'Transfer-Encoding'
    ];

    private const array CREDENTIALS = ['Authorization', 'Cookie', 'Proxy-Authorization'];

    private function __construct(private array $names)
    {
    }

    public static function content(): DroppedHeaders
    {
        return new DroppedHeaders(names: DroppedHeaders::CONTENT);
    }

    public static function credentials(): DroppedHeaders
    {
        return new DroppedHeaders(names: DroppedHeaders::CREDENTIALS);
    }

    public function with(string ...$names): DroppedHeaders
    {
        $dropped = $this->names;

        foreach ($names as $name) {
            $dropped[] = HeaderName::from(value: $name)->toString();
        }

        return new DroppedHeaders(names: $dropped);
    }

    public function removedFrom(RequestInterface $request): RequestInterface
    {
        $stripped = $request;

        foreach ($this->names as $name) {
            $stripped = $stripped->withoutHeader($name);
        }

        return $stripped;
    }
}
