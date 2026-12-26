<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Server;

use Psr\Http\Message\ResponseInterface;
use TinyBlocks\Http\Code;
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
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function ok(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with the specified status code, body, and headers.
     *
     * @param mixed $body The body of the response.
     * @param Code $code The HTTP status code for the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated response with the specified status code, body, and headers.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function from(mixed $body, Code $code, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 201 Created status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 201 Created response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function created(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 202 Accepted status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 202 Accepted response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function accepted(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 409 Conflict status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 409 Conflict response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function conflict(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 404 Not Found status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 404 Not Found response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function notFound(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 403 Forbidden status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 403 Forbidden response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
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
     */
    public static function noContent(Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 502 Bad Gateway status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 502 Bad Gateway response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function badGateway(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 400 Bad Request status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 400 Bad Request response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function badRequest(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 401 Unauthorized status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 401 Unauthorized response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function unauthorized(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 503 Service Unavailable status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 503 Service Unavailable response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function serviceUnavailable(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 500 Internal Server Error status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 500 Internal Server Error response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function internalServerError(mixed $body, Headerable ...$headers): ResponseInterface;

    /**
     * Creates a response with a 422 Unprocessable Entity status.
     *
     * @param mixed $body The body of the response.
     * @param Headerable ...$headers Optional additional headers for the response.
     * @return ResponseInterface The generated 422 Unprocessable Entity response.
     * @throws ResponseBodyIsNotEncodable If the body cannot be encoded as JSON, such as one carrying INF or NAN.
     */
    public static function unprocessableEntity(mixed $body, Headerable ...$headers): ResponseInterface;
}
