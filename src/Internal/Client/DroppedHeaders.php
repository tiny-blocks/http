<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;

enum DroppedHeaders
{
    case CONTENT;
    case CREDENTIALS;

    public function removedFrom(RequestInterface $request): RequestInterface
    {
        $names = match ($this) {
            DroppedHeaders::CONTENT     => [
                'Content-Type',
                'Content-Length',
                'Content-Encoding',
                'Content-Language',
                'Content-Location',
                'Transfer-Encoding'
            ],
            DroppedHeaders::CREDENTIALS => ['Authorization', 'Cookie', 'Proxy-Authorization']
        };
        $stripped = $request;

        foreach ($names as $name) {
            $stripped = $stripped->withoutHeader($name);
        }

        return $stripped;
    }
}
