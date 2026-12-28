<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\ForwardedNode;

enum ParameterName: string
{
    case BY = 'by';
    case FOR = 'for';
    case HOST = 'host';
    case PROTO = 'proto';

    public function canonical(#[SensitiveParameter] string $value): string
    {
        return match ($this) {
            self::BY, self::FOR => ForwardedNode::from(value: $value)->toString(),
            self::HOST          => Host::from(value: $value)->toString(),
            self::PROTO         => Proto::from(value: $value)->toString()
        };
    }
}
