<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

use Psr\Http\Message\ServerRequestInterface;

final readonly class RouteParameters
{
    private const array ROUTE_MEMBERS = [
        RouteAccessor::ARGUMENTS,
        RouteAccessor::MATCHED_PARAMS,
        RouteAccessor::PARAMETERS,
        RouteAccessor::PARAMS,
        RouteProperty::ARGUMENTS,
        RouteProperty::PARAMS,
        RouteProperty::VARS,
        RouteProperty::PARAMETERS
    ];

    private function __construct(private array $parameters)
    {
    }

    public static function from(mixed $attribute): RouteParameters
    {
        $members = is_object($attribute) ? RouteParameters::ROUTE_MEMBERS : [];

        foreach ($members as $member) {
            $parameters = $member->readFrom(route: $attribute);

            if (is_array($parameters)) {
                return new RouteParameters(parameters: $parameters);
            }
        }

        return new RouteParameters(parameters: is_array($attribute) ? $attribute : []);
    }

    public function isEmpty(): bool
    {
        return $this->parameters === [];
    }

    public function valueOf(string $key, ServerRequestInterface $request): mixed
    {
        return array_key_exists($key, $this->parameters) ? $this->parameters[$key] : $request->getAttribute($key);
    }
}
