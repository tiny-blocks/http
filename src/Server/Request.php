<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Server;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Attribute;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;
use TinyBlocks\Http\Exceptions\MethodIsUnknown;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Internal\HeaderValue;
use TinyBlocks\Http\Internal\Server\Request\Decoder;
use TinyBlocks\Http\Internal\Server\Stream\StreamFactory;
use TinyBlocks\Http\Method;
use TinyBlocks\Http\Server\Decoded\DecodedRequest;
use TinyBlocks\Http\Server\Decoded\QueryParameters;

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
     * Returns the query parameters carried by the request URI.
     *
     * @return QueryParameters The QueryParameters value object built from the request.
     */
    public function query(): QueryParameters
    {
        return QueryParameters::from(request: $this->request);
    }

    /**
     * Decodes the PSR-7 server request into a typed view of URI and body.
     *
     * <p>The body is read and decoded on every call, so keep the result instead of calling this again. An
     * <code>application/x-www-form-urlencoded</code> or <code>multipart/form-data</code> body gives its fields, and
     * any other one is read as JSON. A JSON object or array is read as such whatever its declared type.</p>
     *
     * @return DecodedRequest A decoded view exposing the URI and the parsed body.
     */
    public function decode(): DecodedRequest
    {
        return Decoder::from(request: $this->request)->decode();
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

        $value = HeaderValue::from(value: implode(', ', $this->request->getHeader($name)));

        return Attribute::from(value: $value->toString());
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
     */
    public function rawBody(): string
    {
        return StreamFactory::fromStream(stream: $this->request->getBody())->content();
    }
}
