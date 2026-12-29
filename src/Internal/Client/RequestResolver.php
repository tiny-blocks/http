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
    private const array ACCEPT_JSON = ['Accept' => 'application/json'];
    private const array JSON_CONTENT = ['Content-Type' => 'application/json'];

    private function __construct(
        private BaseUrl $baseUrl,
        private Headers $contentHeaders,
        private Headers $defaultHeaders
    ) {
    }

    public static function withBaseUrl(BaseUrl $baseUrl, Headers $defaultHeaders): RequestResolver
    {
        $withAccept = $defaultHeaders->mergedWith(other: Headers::fromArray(entries: self::ACCEPT_JSON));

        return new RequestResolver(
            baseUrl: $baseUrl,
            contentHeaders: $withAccept->mergedWith(other: Headers::fromArray(entries: self::JSON_CONTENT)),
            defaultHeaders: $withAccept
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
            ->withMergedHeaders(defaults: is_null($request->body()) ? $this->defaultHeaders : $this->contentHeaders)
            ->withPathParameters(pathParameters: null)
            ->withQueryParameters(queryParameters: null);
    }
}
