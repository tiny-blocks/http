<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Internal\HeaderField;

final readonly class DeferredHeaders
{
    public function __construct(private array $resolutions)
    {
    }

    public function resolvedOn(RequestInterface $request): RequestInterface
    {
        $resolved = $request;

        foreach ($this->resolutions as $name => $resolution) {
            $value = $resolution();

            if (is_null($value) || $value === '') {
                continue;
            }

            $field = HeaderField::from(name: (string)$name, value: $value);
            $resolved = $resolved->withHeader($field->name, $field->lines);
        }

        return $resolved;
    }
}
