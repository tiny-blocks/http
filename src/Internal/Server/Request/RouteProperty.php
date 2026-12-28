<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

enum RouteProperty: string
{
    case VARS = 'vars';
    case PARAMS = 'params';
    case ARGUMENTS = 'arguments';
    case PARAMETERS = 'parameters';

    public function readFrom(object $route): mixed
    {
        return property_exists($route, $this->value) ? ($route->{$this->value} ?? null) : null;
    }
}
