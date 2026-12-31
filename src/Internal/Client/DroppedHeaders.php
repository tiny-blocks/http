<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\HeaderField;

final readonly class DroppedHeaders
{
    private const array CONTENT = [
        'Digest',
        'Expect',
        'Trailer',
        'Repr-Digest',
        'Content-Type',
        'Content-Range',
        'Last-Modified',
        'Content-Digest',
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

    public static function none(): DroppedHeaders
    {
        return new DroppedHeaders(names: []);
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
        $dropped = array_map(
            static fn(string $name): string => HeaderField::from(name: $name, value: [])->name,
            array_values($names)
        );

        return new DroppedHeaders(names: [...$this->names, ...$dropped]);
    }

    public function leftOutOf(Headers $headers): Headers
    {
        $kept = $headers;

        foreach ($this->names as $name) {
            $kept = $kept->without(name: $name);
        }

        return $kept;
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
