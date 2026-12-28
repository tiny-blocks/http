<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\CacheControl;

enum Directives: string
{
    case PUBLIC = 'public';
    case MAX_AGE = 'max-age';
    case PRIVATE = 'private';
    case NO_CACHE = 'no-cache';
    case NO_STORE = 'no-store';
    case IMMUTABLE = 'immutable';
    case NO_TRANSFORM = 'no-transform';
    case SHARED_MAX_AGE = 's-maxage';
    case STALE_IF_ERROR = 'stale-if-error';
    case MUST_REVALIDATE = 'must-revalidate';
    case PROXY_REVALIDATE = 'proxy-revalidate';
    case STALE_WHILE_REVALIDATE = 'stale-while-revalidate';

    public function withSeconds(int $seconds): string
    {
        $template = '%s=%d';

        return sprintf($template, $this->value, $seconds);
    }

    public function toHeaderValue(): string
    {
        return $this->value;
    }
}
