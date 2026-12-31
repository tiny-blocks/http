<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Server;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Attribute;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;
use TinyBlocks\Http\Exceptions\MethodIsUnknown;
use TinyBlocks\Http\Exceptions\RequestBodyIsIncomplete;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotJson;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\HeaderField;
use TinyBlocks\Http\Internal\Server\Request\RequestPayload;
use TinyBlocks\Http\Internal\Stream\StreamContent;
use TinyBlocks\Http\Method;
use TinyBlocks\Http\Server\Decoded\DecodedRequest;
use TinyBlocks\Http\Server\Decoded\QueryParameters;
use TinyBlocks\Http\Server\Decoded\Uri;

/**
 * Typed wrapper around an incoming PSR-7 server request.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Messages
 */
final readonly class Request
{
    private function __construct(private ServerRequestInterface $request)
    {
    }

    /**
     * Creates a Request wrapping a PSR-7 server request.
     *
     * @param ServerRequestInterface $request The incoming PSR-7 server request.
     * @return Request A wrapper exposing typed accessors over the PSR-7 request.
     */
    public static function from(ServerRequestInterface $request): Request
    {
        return new Request(request: $request);
    }

    /**
     * Returns the URI of the request, with its route parameters and its query.
     *
     * <p>The body is not read, unlike with {@see Request::decode()}.</p>
     *
     * @return Uri The Uri value object built from the request.
     */
    public function uri(): Uri
    {
        return Uri::from(request: $this->request);
    }

    /**
     * Returns the body of the request, or an empty one when it cannot be decoded.
     *
     * <p>The body is read and decoded on every call, so keep the result instead of calling this again. An
     * <code>application/x-www-form-urlencoded</code> or <code>multipart/form-data</code> body gives its fields, and
     * any other one is read as JSON.</p>
     *
     * <p>A JSON object or array is read as such whatever its declared type, so a page of another site can send one
     * without a preflight. An endpoint that authenticates by cookie needs <code>SameSite</code>, a token, or its own
     * check of <code>Content-Type</code>.</p>
     *
     * @return Body The decoded body of the request.
     * @throws RequestBodyIsIncomplete If the stream of the request fails or is closed.
     */
    public function body(): Body
    {
        return Body::fromServerRequest(request: $this->request);
    }

    /**
     * Returns the query parameters carried by the request URI.
     *
     * @return QueryParameters The QueryParameters value object built from the request.
     */
    public function query(): QueryParameters
    {
        return QueryParameters::from(request: $this->request);
    }

    /**
     * Returns a cookie sent with the request wrapped as a typed Attribute, or null when absent.
     *
     * <p>PHP replaces the dots and the spaces of a cookie name with underscores. A cookie sent as
     * <code>name[key]</code> is an array under <code>name</code>, read through {@see Attribute::toArray()}.</p>
     *
     * @param string $name The cookie name to look up, case-sensitively.
     * @return Attribute|null The Attribute wrapping the decoded value, or null when the cookie is absent.
     */
    public function cookie(string $name): ?Attribute
    {
        $value = ($this->request->getCookieParams()[$name] ?? null);

        return is_null($value) ? null : Attribute::from(value: $value);
    }

    /**
     * Decodes the PSR-7 server request into a typed view of URI and body.
     *
     * <p>The body is read and decoded on every call, by the rules of {@see Request::body()}, so keep the result
     * instead of calling this again. Its declared type is not checked, so an endpoint that authenticates by cookie
     * needs <code>SameSite</code>, a token, or its own check of <code>Content-Type</code>.</p>
     *
     * @return DecodedRequest A decoded view exposing the URI and the parsed body.
     * @throws RequestBodyIsIncomplete If the stream of the request fails or is closed.
     */
    public function decode(): DecodedRequest
    {
        return DecodedRequest::from(uri: $this->uri(), body: $this->body());
    }

    /**
     * Returns a single header value wrapped as a typed Attribute, or null when absent.
     *
     * <p>Only the named header is read, so any other one the request carries, whatever its value, does not matter.</p>
     *
     * @param string $name The header name to look up, case-insensitively.
     * @return Attribute|null The Attribute wrapping the folded value, or null when the header is absent.
     * @throws HeaderValueIsInvalid If the value contains a forbidden control character.
     */
    public function header(string $name): ?Attribute
    {
        if (!$this->request->hasHeader($name)) {
            return null;
        }

        $field = HeaderField::from(name: $name, value: implode(', ', $this->request->getHeader($name)));

        return Attribute::from(value: $field->value());
    }

    /**
     * Returns the HTTP method as a typed enum.
     *
     * @return Method The HTTP method of the underlying PSR-7 request.
     * @throws MethodIsUnknown If the method has no named Method case.
     */
    public function method(): Method
    {
        $method = $this->request->getMethod();

        return (Method::tryFrom($method) ?? throw MethodIsUnknown::for(method: $method));
    }

    /**
     * Returns the headers carried by the request.
     *
     * @return Headers The headers folded into a case-insensitive collection.
     * @throws HeaderNameIsInvalid If the name of a header violates RFC 9110 token rules.
     * @throws HeaderValueIsInvalid If the value of a header contains a forbidden control character.
     */
    public function headers(): Headers
    {
        return Headers::fromMessage(message: $this->request);
    }

    /**
     * Returns the raw, undecoded request body exactly as received.
     *
     * <p>The body is read without JSON decoding, preserving the exact bytes required to verify a
     * signature computed over the raw payload. Seekable streams are rewound, so a later call to
     * {@see Request::decode()} still observes the full body.</p>
     *
     * @return string The raw request body, or an empty string when the body is empty.
     * @throws RequestBodyIsIncomplete If the stream of the request fails or is closed.
     */
    public function rawBody(): string
    {
        return StreamContent::of(stream: $this->request->getBody())->whole();
    }

    /**
     * Returns the body of the request read as JSON only, or an empty one when it is not a JSON object or array.
     *
     * <p>For an endpoint that accepts no form. {@see Request::body()} and {@see Request::bodyOrFail()} give the fields
     * of an <code>application/x-www-form-urlencoded</code> or <code>multipart/form-data</code> body, and this method
     * never does, not even the ones the PSR-7 request already parsed.</p>
     *
     * <p>An empty body, a malformed document, and a JSON scalar or null give an empty Body, with no exception, as in
     * {@see Request::body()}. A JSON list gives its elements by position. When the raw body is empty and the
     * <code>Content-Type</code> names no form, the parsed body of the request is used, so give the request with the
     * <code>Content-Type</code> it was received with.</p>
     *
     * <p>A JSON object or array is read whatever its declared type, so this method does not replace a check of
     * <code>Content-Type</code> against a request that another site makes.</p>
     *
     * @return Body The decoded body of the request.
     * @throws RequestBodyIsIncomplete If the stream of the request fails or is closed.
     */
    public function jsonBody(): Body
    {
        return Body::fromArray(data: RequestPayload::fromJson(request: $this->request)->toArray());
    }

    /**
     * Returns the body of the request, refusing one that is neither a form nor a JSON object or array.
     *
     * <p>The strict counterpart of {@see Request::body()}, for a caller that must not take a truncated document for
     * an empty payload. An empty body gives an empty Body, or the fields the PSR-7 request already parsed. A form
     * gives its fields, and none for a <code>multipart/form-data</code> body that the framework did not parse.</p>
     *
     * @return Body The decoded body of the request.
     * @throws RequestBodyIsNotJson If the body is neither empty, nor a form, nor a JSON object or array.
     * @throws RequestBodyIsIncomplete If the stream of the request fails or is closed.
     */
    public function bodyOrFail(): Body
    {
        return Body::fromArray(data: RequestPayload::from(request: $this->request)->toArrayOrFail());
    }
}
