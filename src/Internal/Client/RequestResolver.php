<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Exceptions\MalformedPath;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\Client\Exceptions\PathContainsControlChars;
use TinyBlocks\Http\Internal\Client\Exceptions\PathContainsScheme;
use TinyBlocks\Http\Internal\Client\Exceptions\PathLeavesBaseUrl;
use TinyBlocks\Http\Internal\Client\Exceptions\PathParameterIsInvalid;

final readonly class RequestResolver
{
    private const array JSON_DEFAULTS = [
        'Accept'       => 'application/json',
        'Content-Type' => 'application/json'
    ];

    private function __construct(private BaseUrl $baseUrl, private Headers $defaultHeaders)
    {
    }

    public static function withBaseUrl(BaseUrl $baseUrl, Headers $defaultHeaders): RequestResolver
    {
        $jsonDefaults = Headers::fromArray(entries: RequestResolver::JSON_DEFAULTS);

        return new RequestResolver(
            baseUrl: $baseUrl,
            defaultHeaders: $defaultHeaders->mergedWith(other: $jsonDefaults)
        );
    }

    public function resolve(Request $request): Request
    {
        try {
            $address = $this->baseUrl->addressOf(request: $request);
        } catch (PathContainsScheme | PathContainsControlChars | PathLeavesBaseUrl | PathParameterIsInvalid $failure) {
            throw MalformedPath::fromRequest(request: $request, previous: $failure);
        }

        return $request
            ->withUrl(url: $address)
            ->withMergedHeaders(defaults: $this->defaultHeaders)
            ->withPathParameters(pathParameters: null)
            ->withQueryParameters(queryParameters: null);
    }
}
