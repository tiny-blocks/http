<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

use Psr\Http\Message\ServerRequestInterface;

final readonly class RouteScope
{
    public const string DEFAULT = '__route__';

    private const array ALTERNATIVES = ['_route_params', 'route', 'routing', 'routeResult', 'routeInfo'];

    private function __construct(private string $attributeName)
    {
    }

    public static function of(string $attributeName): RouteScope
    {
        return new RouteScope(attributeName: $attributeName);
    }

    public function valueOf(string $key, ServerRequestInterface $request): mixed
    {
        $attribute = $request->getAttribute($this->attributeName);

        if (is_scalar($attribute)) {
            return $attribute;
        }

        $alternatives = $this->attributeName === RouteScope::DEFAULT ? RouteScope::ALTERNATIVES : [];

        foreach ([$this->attributeName, ...$alternatives] as $attributeName) {
            $parameters = RouteParameters::from(attribute: $request->getAttribute($attributeName));

            if (!$parameters->isEmpty()) {
                return $parameters->valueOf(key: $key, request: $request);
            }
        }

        return $request->getAttribute($key);
    }
}
