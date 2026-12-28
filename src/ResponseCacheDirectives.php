<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use TinyBlocks\Http\Internal\MaxAgeSeconds;
use TinyBlocks\Http\Internal\Server\CacheControl\Directives;

/**
 * Represents a single Cache-Control directive for HTTP responses.
 *
 * <p>Give one directive to a response as it is, or fold several into one header through {@see CacheControl}. A
 * negative number of seconds is written as 0.</p>
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Cache-Control#cache_directives
 */
final readonly class ResponseCacheDirectives implements Headerable
{
    private function __construct(private string $value)
    {
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>max-age</code> directive.
     *
     * @param int|MaxAge $maxAgeInWholeSeconds The maximum time a response may be cached, in whole seconds or
     *                                         as a named MaxAge lifetime.
     * @return ResponseCacheDirectives A directive instructing caches to store the response for at most the given
     *                                 number of seconds.
     */
    public static function maxAge(int|MaxAge $maxAgeInWholeSeconds): ResponseCacheDirectives
    {
        $seconds = MaxAgeSeconds::of(maxAge: $maxAgeInWholeSeconds);

        return new ResponseCacheDirectives(value: Directives::MAX_AGE->withSeconds(seconds: $seconds));
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>public</code> directive.
     *
     * <p>It also lets a shared cache reuse the response to a request that carries <code>Authorization</code>.</p>
     *
     * @return ResponseCacheDirectives A directive that allows any cache, shared ones included, to store the response.
     * @see https://www.rfc-editor.org/rfc/rfc9111#section-5.2.2.9
     */
    public static function public(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::PUBLIC->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>no-cache</code> directive.
     *
     * @return ResponseCacheDirectives A directive that requires caches to validate the response with the origin
     *                                 before serving it.
     */
    public static function noCache(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::NO_CACHE->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>no-store</code> directive.
     *
     * @return ResponseCacheDirectives A directive that forbids caches from storing any part of the response.
     */
    public static function noStore(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::NO_STORE->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>private</code> directive.
     *
     * <p>Without it, a shared cache may store a response that has a <code>max-age</code>, even one that sets a
     * cookie.</p>
     *
     * @return ResponseCacheDirectives A directive that forbids shared caches from storing the response, which is
     *                                 intended for a single user.
     * @see https://www.rfc-editor.org/rfc/rfc9111#section-5.2.2.7
     */
    public static function private(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::PRIVATE->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>immutable</code> directive.
     *
     * <p>It acts only together with <code>max-age</code>.</p>
     *
     * @return ResponseCacheDirectives A directive that lets caches skip the validation of a fresh response when the
     *                                 user reloads the page.
     * @see https://www.rfc-editor.org/rfc/rfc8246
     */
    public static function immutable(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::IMMUTABLE->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>no-transform</code> directive.
     *
     * @return ResponseCacheDirectives A directive that forbids intermediaries from transforming the response.
     */
    public static function noTransform(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::NO_TRANSFORM->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>s-maxage</code> directive.
     *
     * <p>It also lets a shared cache reuse the response to a request that carries <code>Authorization</code>.</p>
     *
     * @param int|MaxAge $seconds The maximum time a shared cache may keep the response, in whole seconds or as a
     *                            named MaxAge lifetime.
     * @return ResponseCacheDirectives A directive that takes the place of <code>max-age</code> in shared caches.
     * @see https://www.rfc-editor.org/rfc/rfc9111#section-5.2.2.10
     */
    public static function sharedMaxAge(int|MaxAge $seconds): ResponseCacheDirectives
    {
        $period = MaxAgeSeconds::of(maxAge: $seconds);

        return new ResponseCacheDirectives(value: Directives::SHARED_MAX_AGE->withSeconds(seconds: $period));
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>stale-if-error</code> directive without its seconds.
     *
     * @return ResponseCacheDirectives A directive that caches may ignore, because it is incomplete.
     * @deprecated RFC 5861 requires the number of seconds. Use {@see ResponseCacheDirectives::staleIfErrorFor()}.
     */
    public static function staleIfError(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::STALE_IF_ERROR->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>must-revalidate</code> directive.
     *
     * @return ResponseCacheDirectives A directive that forbids using a stale response.
     */
    public static function mustRevalidate(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::MUST_REVALIDATE->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>proxy-revalidate</code> directive.
     *
     * @return ResponseCacheDirectives A directive that forbids shared caches from using a stale response.
     */
    public static function proxyRevalidate(): ResponseCacheDirectives
    {
        return new ResponseCacheDirectives(value: Directives::PROXY_REVALIDATE->toHeaderValue());
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>stale-if-error</code> directive.
     *
     * @param int|MaxAge $seconds The time a response may still be served after it becomes stale, in whole seconds
     *                            or as a named MaxAge lifetime.
     * @return ResponseCacheDirectives A directive that allows caches to serve a stale response for at most the given
     *                                 number of seconds when the origin fails.
     * @see https://www.rfc-editor.org/rfc/rfc5861#section-4
     */
    public static function staleIfErrorFor(int|MaxAge $seconds): ResponseCacheDirectives
    {
        $period = MaxAgeSeconds::of(maxAge: $seconds);

        return new ResponseCacheDirectives(value: Directives::STALE_IF_ERROR->withSeconds(seconds: $period));
    }

    /**
     * Builds a ResponseCacheDirectives with the <code>stale-while-revalidate</code> directive.
     *
     * <p>It acts only together with <code>max-age</code>.</p>
     *
     * @param int|MaxAge $seconds The time a response may still be served after it becomes stale, in whole seconds
     *                            or as a named MaxAge lifetime.
     * @return ResponseCacheDirectives A directive that allows caches to serve a stale response for at most the given
     *                                 number of seconds while they validate it in the background.
     * @see https://www.rfc-editor.org/rfc/rfc5861#section-3
     */
    public static function staleWhileRevalidateFor(int|MaxAge $seconds): ResponseCacheDirectives
    {
        $period = MaxAgeSeconds::of(maxAge: $seconds);

        return new ResponseCacheDirectives(value: Directives::STALE_WHILE_REVALIDATE->withSeconds(seconds: $period));
    }

    public function toArray(): array
    {
        return ['Cache-Control' => [$this->value]];
    }

    /**
     * Returns the ResponseCacheDirectives as a string.
     *
     * @return string The Cache-Control directive header value.
     */
    public function toString(): string
    {
        return $this->value;
    }
}
