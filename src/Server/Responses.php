<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Server;

use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\BodyTypeIsUnsupported;
use TinyBlocks\Http\Exceptions\HeaderIsConnectionSpecific;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;
use TinyBlocks\Http\Exceptions\ResponseBodyIsNotEncodable;
use TinyBlocks\Http\Headerable;

/**
 * Contract for factories that build PSR-7 responses with semantic HTTP status helpers.
 *
 * Implemented by <code>Server\Response</code>.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Status
 */
interface Responses
{
    /**
     * Creates a response with a 200 OK status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 200 OK response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function ok(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with the specified status code, body, and headers.
     *
     * A 1xx, 204, 205 or 304 response cannot have content, so its body is left out, and it gets no default media type.
     *
     * @param mixed $body The body of the response.
     * @param Code $code The HTTP status code for the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated response with the specified status code, body, and headers.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function from(mixed $body, Code $code, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 201 Created status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 201 Created response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function created(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 202 Accepted status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 202 Accepted response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function accepted(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 409 Conflict status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 409 Conflict response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function conflict(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 404 Not Found status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 404 Not Found response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function notFound(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 403 Forbidden status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 403 Forbidden response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function forbidden(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 204 No Content status.
     *
     * Unlike the body-carrying helpers, this one adds no default media type: there is no payload to describe, and
     * a Content-Type over zero bytes makes a strict client parse a body that was never sent. A ContentType passed
     * by the caller is still honored.
     *
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 204 No Content response.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function noContent(Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 502 Bad Gateway status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 502 Bad Gateway response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function badGateway(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 400 Bad Request status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 400 Bad Request response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function badRequest(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 401 Unauthorized status.
     *
     * RFC 9110 section 15.5.2 requires a 401 to carry a <code>WWW-Authenticate</code> header, and the library cannot
     * know the challenge, so give it.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 401 Unauthorized response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function unauthorized(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 503 Service Unavailable status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 503 Service Unavailable response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function serviceUnavailable(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 500 Internal Server Error status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 500 Internal Server Error response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function internalServerError(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 422 Unprocessable Entity status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 422 Unprocessable Entity response.
     * @throws BodyTypeIsUnsupported If the body is an object that declares no JSON of its own, or a resource.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     * @throws HeaderNameIsInvalid If the name of a header is empty or carries a forbidden character.
     * @throws HeaderValueIsInvalid If the value of a header carries a control character other than the tab.
     * @throws HeaderIsConnectionSpecific If a header describes the connection, such as <code>Transfer-Encoding</code>.
     */
    public static function unprocessableEntity(mixed $body, Headerable ...$headers): ResponseInterface;
}
