<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use SensitiveParameter;
use TinyBlocks\Http\Client\Transport;
use TinyBlocks\Http\Exceptions\BaseUrlIsInvalid;
use TinyBlocks\Http\Exceptions\BaseUrlIsNotHttps;
use TinyBlocks\Http\Exceptions\HttpConfigurationInvalid;
use TinyBlocks\Http\Internal\Client\BaseUrl;

/**
 * Fluent builder for <code>Http</code> instances.
 *
 * Accepts a base URL and Transport in any order. A missing one is reported only when
 * <code>HttpBuilder::build()</code> is called.
 */
final readonly class HttpBuilder
{
    private BaseUrlSchemes $baseUrlSchemes;

    public function __construct(
        private ?string $baseUrl,
        private ?Transport $transport,
        private ?Headers $defaultHeaders
    ) {
        $this->baseUrlSchemes = BaseUrlSchemes::HTTP_AND_HTTPS;
    }

    /**
     * Assembles the configured Http facade.
     *
     * Both a base URL and a transport must have been supplied via withBaseUrl()
     * and withTransport() before this call.
     *
     * @return Http A configured Http facade.
     * @throws BaseUrlIsInvalid If the base URL given to the constructor is not an accepted form.
     * @throws BaseUrlIsNotHttps If only https is accepted and the base URL is empty or not https.
     * @throws HttpConfigurationInvalid When the base URL or the transport is missing.
     */
    public function build(): Http
    {
        if (is_null($this->transport)) {
            throw HttpConfigurationInvalid::missingTransport();
        }

        if (is_null($this->baseUrl)) {
            throw HttpConfigurationInvalid::missingBaseUrl();
        }

        $baseUrl = BaseUrl::from(value: $this->baseUrl)->restrictedTo(schemes: $this->baseUrlSchemes);

        return Http::with(
            baseUrl: $baseUrl->toString(),
            transport: $this->transport,
            defaultHeaders: ($this->defaultHeaders ?? Headers::empty())
        );
    }

    /**
     * Returns a new builder carrying the given base URL.
     *
     * @param string $url The absolute base URL prepended to every request path.
     * @return HttpBuilder A new builder instance.
     * @throws BaseUrlIsInvalid If the URL is not empty and is not an http:// or https:// URL with a valid host and
     *                          port and no fragment. Validation happens immediately, before build() is called.
     */
    public function withBaseUrl(#[SensitiveParameter] string $url): HttpBuilder
    {
        $baseUrl = BaseUrl::from(value: $url);

        return clone($this, ['baseUrl' => $baseUrl->toString()]);
    }

    /**
     * Returns a new builder carrying the given transport.
     *
     * @param Transport $transport The transport that will deliver resolved requests.
     * @return HttpBuilder A new builder instance.
     */
    public function withTransport(Transport $transport): HttpBuilder
    {
        return clone($this, ['transport' => $transport]);
    }

    /**
     * Returns a new builder accepting only the given schemes in the base URL.
     *
     * <p>The base URL is checked by build(), whatever the order of the calls. A builder accepts http, https and the
     * empty base URL unless told otherwise. Give another case for a local environment to keep the same chain of
     * calls.</p>
     *
     * <p>A request cannot go around the base URL: one whose URL carries a scheme, <code>https</code> included, or a
     * host raises MalformedPath. Redirects are followed by the PSR-18 client, so restrict them with
     * <code>RedirectPolicy::httpsOnly()</code>.</p>
     *
     * @param BaseUrlSchemes $schemes The schemes accepted in the base URL.
     * @return HttpBuilder A new builder instance.
     */
    public function withBaseUrlSchemes(BaseUrlSchemes $schemes): HttpBuilder
    {
        return clone($this, ['baseUrlSchemes' => $schemes]);
    }

    /**
     * Returns a new builder carrying the given default headers.
     *
     * <p>The default headers are merged beneath the per-request headers on every request, after
     * the JSON defaults. A header set explicitly on a request always wins over a default.</p>
     *
     * @param Headers $headers The default headers applied to every request.
     * @return HttpBuilder A new builder instance.
     */
    public function withDefaultHeaders(Headers $headers): HttpBuilder
    {
        return clone($this, ['defaultHeaders' => $headers]);
    }
}
