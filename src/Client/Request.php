<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client;

use BackedEnum;
use SensitiveParameter;
use Stringable;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotEncodable;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\Client\BodyEncoding;
use TinyBlocks\Http\Internal\Client\DroppedHeaders;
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
        private DroppedHeaders $dropped,
        private Headers $headers,
        private BodyEncoding $bodyEncoding,
        private ?array $pathParameters,
        private ?array $queryParameters
    ) {
    }

    /**
     * Builds a Request for any HTTP method, including those not covered by the six shortcut factories.
     *
     * Use this factory when the target method is <code>QUERY</code>, <code>TRACE</code>, <code>CONNECT</code>,
     * <code>OPTIONS</code>, or any other method not represented by a dedicated shortcut.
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
            dropped: DroppedHeaders::none(),
            headers: ($headers ?? Headers::empty()),
            bodyEncoding: BodyEncoding::JSON,
            pathParameters: null,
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
        return clone($this, ['url' => $url]);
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
    public function withHeader(string $name, #[SensitiveParameter] string $value): Request
    {
        return clone($this, ['headers' => $this->headers->with(name: $name, value: $value)]);
    }

    /**
     * Returns the body encoded as it is sent on the wire.
     *
     * <p>The body is JSON unless the request was given a form through {@see Request::withFormBody()}, whatever
     * the <code>Content-Type</code> header says. A custom Transport sends these bytes instead of encoding
     * <code>body()</code> again, and a test asserts on them.</p>
     *
     * <p>In JSON, an object without public properties is sent as what it declares: its <code>JsonSerializable</code>
     * form, its <code>Serializable</code> array, or its <code>Stringable</code> text. An enum without values is sent
     * as the name of the case. Invalid UTF-8 is replaced by the character U+FFFD.</p>
     *
     * @return string|null The encoded body, or null when absent.
     * @throws RequestBodyIsNotEncodable If a JSON body carries a value JSON cannot represent, such as INF or NAN.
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
     *     <li>An object without public properties is sent as its <code>JsonSerializable</code> form, its
     *     <code>Serializable</code> array, or its <code>Stringable</code> text. One that has none of them is
     *     omitted.</li>
     *     <li>An enum without values is sent as the name of the case.</li>
     * </ul>
     *
     * <p>A server that expects another form, such as the word <code>true</code>, is given it as a string.</p>
     *
     * @param array<string, mixed> $fields The form fields, by name.
     * @return Request A new instance carrying the form.
     */
    public function withFormBody(array $fields): Request
    {
        $contentType = Headers::from(ContentType::applicationFormUrlencoded());

        return clone($this, [
            'body'         => $fields,
            'headers'      => $this->headers->mergedWith(other: $contentType),
            'bodyEncoding' => BodyEncoding::FORM
        ]);
    }

    /**
     * Returns a copy of the Request without the named header, whatever its casing.
     *
     * <p>A header that the client would add by default is left out as well. An API that refuses a request without a
     * body that carries <code>Content-Type: application/json</code> is sent one without it this way. A header of the
     * same name set later, by {@see Request::withHeader()} or by the form of {@see Request::withFormBody()}, is
     * sent.</p>
     *
     * @param string $name The name of the header to leave out.
     * @return Request A new instance sent without the header.
     * @throws HeaderNameIsInvalid If the name violates RFC 9110 token rules.
     */
    public function withoutHeader(string $name): Request
    {
        return clone($this, [
            'dropped' => $this->dropped->with($name),
            'headers' => $this->headers->without(name: $name)
        ]);
    }

    /**
     * Returns the path parameters.
     *
     * @return array<int|string, scalar|Stringable|BackedEnum>|null The values written in the placeholders of the URL,
     *                                                              or null when absent.
     */
    public function pathParameters(): ?array
    {
        return $this->pathParameters;
    }

    /**
     * Returns a copy of the Request with the body replaced by a JSON object.
     *
     * <p>The fields are sent as a JSON object whatever their names are, and as <code>{}</code> when there are none,
     * where an empty array body is sent as <code>[]</code>. A list inside a field is still a list.</p>
     *
     * @param array<string, mixed> $fields The fields of the object, by name.
     * @return Request A new instance carrying the JSON object.
     */
    public function withObjectBody(array $fields): Request
    {
        return clone($this, ['body' => $fields, 'bodyEncoding' => BodyEncoding::OBJECT]);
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
     * headers whose names match existing entries regardless of casing are skipped, and so are the ones
     * removed through {@see Request::withoutHeader()}.
     *
     * @param Headers $defaults The default headers to merge under existing entries.
     * @return Request A new instance carrying the merged headers.
     */
    public function withMergedHeaders(Headers $defaults): Request
    {
        $kept = $this->dropped->leftOutOf(headers: $defaults);

        return clone($this, ['headers' => $this->headers->mergedWith(other: $kept)]);
    }

    /**
     * Returns a copy of the Request with the path parameters replaced.
     *
     * <p>Each one is written in the path of the URL, in place of the placeholder with its name, such as
     * <code>{userId}</code> in <code>/users/{userId}/cards</code>. The value is percent-encoded, so it is always one
     * piece of the path and cannot lead to another resource, whatever it holds. A slash in it is sent as
     * <code>%2F</code>, which some servers refuse.</p>
     *
     * <p>Sending the request raises <code>MalformedPath</code> when a value is empty, <code>.</code> or
     * <code>..</code>, when a placeholder has no value, and when a name has no placeholder. The query and the fragment
     * of the URL have no placeholders: a value of the query goes in {@see Request::withQueryParameters()}. Without path
     * parameters, the braces of a URL are sent as given.</p>
     *
     * @param array<int|string, scalar|Stringable|BackedEnum>|null $pathParameters The replacement values, by the name
     *   of their placeholder, or null to clear them. An enum gives its value.
     * @return Request A new instance with the replaced path parameters.
     */
    public function withPathParameters(#[SensitiveParameter] ?array $pathParameters): Request
    {
        return clone($this, ['pathParameters' => $pathParameters]);
    }

    /**
     * Returns a copy of the Request with the query parameters replaced.
     *
     * <p>They are appended to the query the URL already carries, if any, and written before its fragment. A name in
     * both is sent twice. A value is encoded as a field of {@see Request::withFormBody()} is, with a space sent as
     * <code>%20</code>.</p>
     *
     * @param array<string, scalar>|null $queryParameters The replacement query string parameters,
     *   or null to clear them.
     * @return Request A new instance with the replaced query parameters.
     */
    public function withQueryParameters(?array $queryParameters): Request
    {
        return clone($this, ['queryParameters' => $queryParameters]);
    }
}
