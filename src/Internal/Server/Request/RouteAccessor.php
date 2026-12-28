<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

enum RouteAccessor: string
{
    case PARAMS = 'getParams';
    case ARGUMENTS = 'getArguments';
    case PARAMETERS = 'getParameters';
    case MATCHED_PARAMS = 'getMatchedParams';

    public function readFrom(object $route): mixed
    {
        $isReadable = method_exists($route, $this->value) && is_callable([$route, $this->value]);

        return $isReadable ? $route->{$this->value}() : null;
    }
}
