<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use TinyBlocks\Http\BaseUrlSchemes;
use TinyBlocks\Http\Exceptions\BaseUrlIsInvalid;
use TinyBlocks\Http\Exceptions\BaseUrlIsNotHttps;

final readonly class BaseUrl
{
    private const string CONTROL_CHARS_PATTERN = '/[\x00-\x1F\x7F]/';

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): BaseUrl
    {
        $isAccepted = BaseUrlSchemes::HTTP_AND_HTTPS->accepts(baseUrl: $value);

        if (!$isAccepted || preg_match(BaseUrl::CONTROL_CHARS_PATTERN, $value) === 1) {
            throw BaseUrlIsInvalid::for(url: $value);
        }

        return new BaseUrl(value: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function restrictedTo(BaseUrlSchemes $schemes): BaseUrl
    {
        return $schemes->accepts(baseUrl: $this->value) ? $this : throw BaseUrlIsNotHttps::create();
    }
}
