<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\StatusCodeIsUnnamed;

final readonly class StatusCode
{
    private const int CLASS_SIZE = 100;

    private function __construct(private int $value)
    {
    }

    public static function from(int $value): StatusCode
    {
        return new StatusCode(value: $value);
    }

    public function code(): Code
    {
        return (Code::tryFrom($this->value) ?? throw StatusCodeIsUnnamed::for(statusCode: $this->value));
    }

    public function describe(): string
    {
        $code = Code::tryFrom($this->value);
        $template = '%d %s';

        return is_null($code) ? (string)$this->value : sprintf($template, $code->value, $code->message());
    }

    public function recognizedCode(): Code
    {
        $classCode = (intdiv($this->value, StatusCode::CLASS_SIZE) * StatusCode::CLASS_SIZE);

        return (Code::tryFrom($this->value) ?? Code::tryFrom($classCode) ?? Code::INTERNAL_SERVER_ERROR);
    }
}
