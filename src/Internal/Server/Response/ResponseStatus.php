<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\StatusCodeIsOutOfRange;

final readonly class ResponseStatus
{
    private const int LOWEST = 100;
    private const int HIGHEST = 599;

    private function __construct(public int $value)
    {
    }

    public static function from(int $value): ResponseStatus
    {
        if ($value < ResponseStatus::LOWEST || $value > ResponseStatus::HIGHEST) {
            throw StatusCodeIsOutOfRange::for(code: $value);
        }

        return new ResponseStatus(value: $value);
    }

    public function reasonPhrase(): string
    {
        return (Code::tryFrom($this->value)?->message() ?? '');
    }
}
