<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use SensitiveParameter;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;
use TinyBlocks\Http\Exceptions\BaseUrlIsInvalid;
use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Http\Internal\Client\BaseUrl;
use TinyBlocks\Http\Internal\Client\RequestResolver;

/**
 * Facade for sending outbound HTTP requests through a configured Transport.
 *
 * Resolves each Request against the configured base URL and JSON defaults before delegating to
 * the Transport. Constructed via the fluent builder returned by <code>Http::create()</code>
 * or the explicit factory <code>Http::with()</code>.
 *
 * <p>A request cannot leave the base URL. One whose path goes above it through <code>..</code> segments, plain or
 * percent-encoded, is refused. Every other path is sent as given, and the PSR-18 client or the server resolves the
 * <code>..</code> segments left in it.</p>
 */
final readonly class Http
{
    private RequestResolver $resolver;

    private function __construct(
        #[SensitiveParameter] string $baseUrl,
        private Transport $transport,
        ?Headers $defaultHeaders
    ) {
        $this->resolver = RequestResolver::withBaseUrl(
            baseUrl: BaseUrl::from(value: $baseUrl),
            defaultHeaders: ($defaultHeaders ?? Headers::empty())
        );
    }

    /**
     * Creates an Http instance directly from a base URL and transport.
     *
     * <p>Explicit single-call alternative to the fluent builder returned by create(). The base
     * URL and transport are required. Default headers are optional and merged beneath the
     * per-request headers on every request.</p>
     *
     * @param string $baseUrl The absolute base URL prepended to every request path.
     * @param Transport $transport The transport that delivers resolved requests.
     * @param Headers|null $defaultHeaders The headers merged under every request, or null for none.
     * @return Http A configured Http facade.
     * @throws BaseUrlIsInvalid If the base URL is not an accepted form.
     */
    public static function with(
        #[SensitiveParameter] string $baseUrl,
        Transport $transport,
        ?Headers $defaultHeaders = null
    ): Http {
        return new Http(baseUrl: $baseUrl, transport: $transport, defaultHeaders: $defaultHeaders);
    }

    /**
     * Returns a fluent builder used to assemble an Http instance.
     *
     * Both a transport and a base URL must be supplied through the builder
     * before calling build(). Otherwise, HttpConfigurationInvalid is raised.
     *
     * @return HttpBuilder A new, empty builder.
     */
    public static function create(): HttpBuilder
    {
        return new HttpBuilder(baseUrl: null, transport: null, defaultHeaders: null);
    }

    /**
     * Sends a request through the configured transport and returns the response.
     *
     * The request is first resolved against the configured base URL and the JSON defaults, which are
     * Accept: application/json and, when the request has a body, Content-Type: application/json. Custom
     * headers in the request override them and {@see Request::withoutHeader()} removes them. A path that
     * escapes the base URL raises MalformedPath before the transport is invoked. Transport-level failures
     * surface as HttpException subclasses.
     *
     * @param Request $request The outbound request to send.
     * @return Response The response returned by the transport.
     * @throws HttpException When request resolution or the transport fails.
     */
    public function send(Request $request): Response
    {
        return $this->transport->send($this->resolver->resolve(request: $request));
    }
}
