<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Method;

enum RetryScope: string
{
    private const string IDEMPOTENCY_KEY = 'Idempotency-Key';

    case ALL_REQUESTS = 'all_requests';
    case IDEMPOTENT_REQUESTS = 'idempotent_requests';

    public function covers(RequestInterface $request): bool
    {
        return $this === self::ALL_REQUESTS
            || (Method::tryFrom($request->getMethod())?->isIdempotent() ?? false)
            || $request->getHeaderLine(self::IDEMPOTENCY_KEY) !== '';
    }
}
