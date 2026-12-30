<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Internal\Client\StatusCode;

/**
 * Raised by {@see Response::orFail()} when an otherwise successful exchange returns a non-2xx status.
 *
 * <p>This is not a transport failure: the request was sent and a well-formed response came back. The
 * exception carries that {@see Response}, so the caller can branch on the status, and inspect the headers and
 * the body in one place, then map it to its own domain exception.</p>
 */
final class HttpResponseUnsuccessful extends RuntimeException implements HttpFailure
{
    private const string REASON_TEMPLATE = 'HTTP response returned a non-success status: %s.';

    private function __construct(private readonly Response $response)
    {
        $template = HttpResponseUnsuccessful::REASON_TEMPLATE;

        parent::__construct(message: sprintf(
            $template,
            StatusCode::from(value: $response->statusCode())->describe()
        ));
    }

    /**
     * Creates an HttpResponseUnsuccessful from the response that has the non-success status.
     *
     * @param Response $response The unsuccessful response, preserved for inspection by the caller.
     * @return HttpResponseUnsuccessful The composed exception describing the unsuccessful response.
     */
    public static function from(Response $response): HttpResponseUnsuccessful
    {
        return new HttpResponseUnsuccessful(response: $response);
    }

    /**
     * Returns the decoded body of the response.
     *
     * <p>A body that is not a JSON object or array gives an empty Body. Its text is in <code>content()</code> of the
     * response.</p>
     *
     * @return Body The decoded body of the unsuccessful response.
     * @throws ResponseBodyTooLarge If the response is streamed and its body exceeds the byte ceiling.
     * @throws ResponseStreamIsClosed If the response is streamed and its stream was closed before the body
     *                                was read whole, by close() or by a first read that failed.
     * @throws ResponseBodyIsIncomplete If the response is streamed and the connection fails while its body is read.
     */
    public function body(): Body
    {
        return $this->response->body();
    }

    /**
     * Returns the status as the Code to decide with, which every status has.
     *
     * <p>A status without a named Code case gives the code of its class, as RFC 9110 asks of a client: a 460 gives
     * <code>BAD_REQUEST</code>, and a 522 gives <code>INTERNAL_SERVER_ERROR</code>. A status outside 100 to 599 gives
     * <code>INTERNAL_SERVER_ERROR</code>. The value of the code is then not the status received, which
     * <code>statusCode()</code> returns.</p>
     *
     * @return Code The named code of the status, or the one of its class.
     * @see https://www.rfc-editor.org/rfc/rfc9110#section-15
     */
    public function code(): Code
    {
        return $this->response->code();
    }

    /**
     * Returns the response that has the non-success status.
     *
     * @return Response The unsuccessful response, with its headers and its body.
     */
    public function response(): Response
    {
        return $this->response;
    }

    /**
     * Returns the non-success status carried by the response, as an integer.
     *
     * @return int The status that triggered the failure, named by the Code enum or not.
     */
    public function statusCode(): int
    {
        return $this->response->statusCode();
    }
}
