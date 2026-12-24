<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client;

use JsonException;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\Client\BodyEncoding;
use TinyBlocks\Http\Method;

/**
 * Immutable outbound HTTP request carrying a URL, optional body, query parameters, method, and headers.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Messages
 */
final readonly class Request
{
    private function __construct(
        private string $url,
        private ?array $body,
        private Method $method,
        private Headers $headers,
        private BodyEncoding $bodyEncoding,
        private ?array $queryParameters
    ) {
    }

    /**
     * Builds a Request for any HTTP method, including those not covered by the six shortcut factories.
     *
     * Use this factory when the target method is <code>OPTIONS</code>, <code>TRACE</code>,
     * <code>CONNECT</code>, or any other method not represented by a dedicated shortcut.
     *
     * @param Method $method The HTTP method used by the request.
     * @param string $url The URL (relative or absolute) the request targets.
     * @param array<string, mixed>|null $body The request body as an associative array, or null when absent.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new immutable request instance.
     */
    public static function for(
        Method $method,
        string $url,
        ?array $body = null,
        ?Headers $headers = null,
        ?array $queryParameters = null
    ): Request {
        return new Request(
            url: $url,
            body: $body,
            method: $method,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Builds a GET request targeting the given URL.
     *
     * @param string $url The URL (relative or absolute) the request targets.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new GET request instance.
     */
    public static function get(string $url, ?Headers $headers = null, ?array $queryParameters = null): Request
    {
        return new Request(
            url: $url,
            body: null,
            method: Method::GET,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Builds a PUT request targeting the given URL.
     *
     * @param string $url The URL (relative or absolute) the request targets.
     * @param array<string, mixed>|null $body The request body as an associative array, or null when absent.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new PUT request instance.
     */
    public static function put(
        string $url,
        ?array $body = null,
        ?Headers $headers = null,
        ?array $queryParameters = null
    ): Request {
        return new Request(
            url: $url,
            body: $body,
            method: Method::PUT,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Builds a HEAD request targeting the given URL.
     *
     * @param string $url The URL (relative or absolute) the request targets.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new HEAD request instance.
     */
    public static function head(string $url, ?Headers $headers = null, ?array $queryParameters = null): Request
    {
        return new Request(
            url: $url,
            body: null,
            method: Method::HEAD,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Builds a POST request targeting the given URL.
     *
     * @param string $url The URL (relative or absolute) the request targets.
     * @param array<string, mixed>|null $body The request body as an associative array, or null when absent.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new POST request instance.
     */
    public static function post(
        string $url,
        ?array $body = null,
        ?Headers $headers = null,
        ?array $queryParameters = null
    ): Request {
        return new Request(
            url: $url,
            body: $body,
            method: Method::POST,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Builds a PATCH request targeting the given URL.
     *
     * @param string $url The URL (relative or absolute) the request targets.
     * @param array<string, mixed>|null $body The request body as an associative array, or null when absent.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new PATCH request instance.
     */
    public static function patch(
        string $url,
        ?array $body = null,
        ?Headers $headers = null,
        ?array $queryParameters = null
    ): Request {
        return new Request(
            url: $url,
            body: $body,
            method: Method::PATCH,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Builds a DELETE request targeting the given URL.
     *
     * @param string $url The URL (relative or absolute) the request targets.
     * @param Headers|null $headers The headers carried by the request, or null to default to an empty set.
     * @param array<string, scalar>|null $queryParameters The query string parameters, or null when absent.
     * @return Request A new DELETE request instance.
     */
    public static function delete(string $url, ?Headers $headers = null, ?array $queryParameters = null): Request
    {
        return new Request(
            url: $url,
            body: null,
            method: Method::DELETE,
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            queryParameters: $queryParameters
        );
    }

    /**
     * Returns the url.
     *
     * @return string The URL the request targets.
     */
    public function url(): string
    {
        return $this->url;
    }

    /**
     * Returns the body.
     *
     * @return array<string, mixed>|null The request body, or null when absent.
     */
    public function body(): ?array
    {
        return $this->body;
    }

    /**
     * Returns the method.
     *
     * @return Method The HTTP method used by the request.
     */
    public function method(): Method
    {
        return $this->method;
    }

    /**
     * Returns the headers.
     *
     * @return Headers The headers carried by the request.
     */
    public function headers(): Headers
    {
        return $this->headers;
    }

    /**
     * Returns a copy of the Request with the URL replaced.
     *
     * @param string $url The replacement URL.
     * @return Request A new instance with the replaced URL.
     */
    public function withUrl(string $url): Request
    {
        return new Request(
            url: $url,
            body: $this->body,
            method: $this->method,
            headers: $this->headers,
            bodyEncoding: $this->bodyEncoding,
            queryParameters: $this->queryParameters
        );
    }

    /**
     * Returns a copy of the Request with the named header replaced or appended.
     *
     * The lookup is case-insensitive, delegating to <code>Headers::with</code>: setting
     * <code>content-type</code> replaces an existing <code>Content-Type</code> entry.
     *
     * @param string $name The header name.
     * @param string $value The replacement or new header value.
     * @return Request A new instance carrying the updated header.
     */
    public function withHeader(string $name, string $value): Request
    {
        return new Request(
            url: $this->url,
            body: $this->body,
            method: $this->method,
            headers: $this->headers->with(name: $name, value: $value),
            bodyEncoding: $this->bodyEncoding,
            queryParameters: $this->queryParameters
        );
    }

    /**
     * Returns the body encoded as it is sent on the wire.
     *
     * <p>The body is JSON unless the request was given a form through {@see Request::withFormBody()}, whatever
     * the <code>Content-Type</code> header says. A custom Transport sends these bytes instead of encoding
     * <code>body()</code> again, and a test asserts on them.</p>
     *
     * @return string|null The encoded body, or null when absent.
     * @throws JsonException If a JSON body carries a value JSON cannot represent, such as INF or NAN.
     */
    public function encodedBody(): ?string
    {
        return is_null($this->body) ? null : $this->bodyEncoding->encode(body: $this->body);
    }

    /**
     * Returns a copy of the Request with the body replaced by a form, sent as application/x-www-form-urlencoded.
     *
     * <p>The <code>Content-Type</code> header is set to <code>application/x-www-form-urlencoded</code> unless the
     * request already carries one, which is kept as is. It wins over the default headers of the client.</p>
     *
     * <p>Fields are encoded as follows:</p>
     * <ul>
     *     <li><code>true</code> is sent as <code>1</code> and <code>false</code> as <code>0</code>.</li>
     *     <li>A field holding null or an empty array is omitted, at any depth.</li>
     *     <li>Nested arrays use brackets, with the index written for a list: <code>tags[0]=a&tags[1]=b</code>.
     *     Brackets are percent-encoded.</li>
     *     <li>A space is sent as <code>+</code>.</li>
     * </ul>
     *
     * <p>A server that expects another form, such as the word <code>true</code>, is given it as a string.</p>
     *
     * @param array<string, mixed> $fields The form fields, by name.
     * @return Request A new instance carrying the form.
     */
    public function withFormBody(array $fields): Request
    {
        return new Request(
            url: $this->url,
            body: $fields,
            method: $this->method,
            headers: $this->headers->mergedWith(other: Headers::from(ContentType::applicationFormUrlencoded())),
            bodyEncoding: BodyEncoding::FORM,
            queryParameters: $this->queryParameters
        );
    }

    /**
     * Returns the query parameters.
     *
     * @return array<string, scalar>|null The query string parameters, or null when absent.
     */
    public function queryParameters(): ?array
    {
        return $this->queryParameters;
    }

    /**
     * Returns a copy of the Request with the given default headers merged in.
     *
     * The merge is case-insensitive, delegating to <code>Headers::mergedWith</code>: default
     * headers whose names match existing entries regardless of casing are skipped.
     *
     * @param Headers $defaults The default headers to merge under existing entries.
     * @return Request A new instance carrying the merged headers.
     */
    public function withMergedHeaders(Headers $defaults): Request
    {
        return new Request(
            url: $this->url,
            body: $this->body,
            method: $this->method,
            headers: $this->headers->mergedWith(other: $defaults),
            bodyEncoding: $this->bodyEncoding,
            queryParameters: $this->queryParameters
        );
    }

    /**
     * Returns a copy of the Request with the query parameters replaced.
     *
     * @param array<string, scalar>|null $queryParameters The replacement query string parameters,
     *   or null to clear them.
     * @return Request A new instance with the replaced query parameters.
     */
    public function withQueryParameters(?array $queryParameters): Request
    {
        return new Request(
            url: $this->url,
            body: $this->body,
            method: $this->method,
            headers: $this->headers,
            bodyEncoding: $this->bodyEncoding,
            queryParameters: $queryParameters
        );
    }
}
