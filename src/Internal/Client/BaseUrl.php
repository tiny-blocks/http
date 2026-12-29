<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\BaseUrlSchemes;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Exceptions\BaseUrlIsInvalid;
use TinyBlocks\Http\Exceptions\BaseUrlIsNotHttps;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class BaseUrl
{
    private const string FRAGMENT = '#';
    private const string HOST_PATTERN = '/^[^ ]+$/D';

    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] string $value): BaseUrl
    {
        $isLocated = $value === '' || preg_match(BaseUrl::HOST_PATTERN, (string)parse_url($value, PHP_URL_HOST)) === 1;
        $isAccepted = BaseUrlSchemes::HTTP_AND_HTTPS->accepts(baseUrl: $value)
            && !str_contains($value, BaseUrl::FRAGMENT)
            && !ControlCharacters::in(text: $value)->arePresent();

        return $isLocated && $isAccepted ? new BaseUrl(value: $value) : throw BaseUrlIsInvalid::for(url: $value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function addressOf(Request $request): string
    {
        $queryParameters = $request->queryParameters();
        $relativeUrl = RelativeUrl::from(template: $request->url(), pathParameters: $request->pathParameters());
        $address = $this->value === '' ? $relativeUrl->toString() : $relativeUrl->under(baseUrl: $this->value);

        return is_null($queryParameters)
            ? $address
            : QueryString::from(parameters: $queryParameters)->addedTo(url: $address);
    }

    public function restrictedTo(BaseUrlSchemes $schemes): BaseUrl
    {
        return $schemes->accepts(baseUrl: $this->value) ? $this : throw BaseUrlIsNotHttps::for(url: $this->value);
    }
}
