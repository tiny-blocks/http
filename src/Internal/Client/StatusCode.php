<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\StatusCodeIsUnnamed;

final class StatusCode
{
    private function __construct()
    {
    }

    public static function codeOf(int $status): Code
    {
        return (Code::tryFrom($status) ?? throw StatusCodeIsUnnamed::for(statusCode: $status));
    }

    public static function describe(int $status): string
    {
        $code = Code::tryFrom($status);
        $template = '%d %s';

        return is_null($code) ? (string)$status : sprintf($template, $code->value, $code->message());
    }
}
