<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use RuntimeException;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Internal\Client\StatusCode;

/**
 * Raised by {@see Response::orFail()} when an otherwise successful exchange returns a non-2xx status.
 *
 * <p>This is not a transport failure: the request was sent and a well-formed response came back. The
 * exception carries the status and the decoded {@see Body} so the caller can branch on the status
 * and inspect the payload in one place, then map it to its own domain exception. A status the
 * {@see Code} enum does not name, such as a 520 from a proxy, stays readable as an integer.</p>
 */
final class HttpResponseUnsuccessful extends RuntimeException implements HttpException
{
    private const string REASON_TEMPLATE = 'HTTP response returned a non-success status: %s.';

    private function __construct(private readonly Body $body, private readonly int $statusCode)
    {
        $template = HttpResponseUnsuccessful::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, StatusCode::from(value: $statusCode)->describe()));
    }

    /**
     * Creates an HttpResponseUnsuccessful from the response status code and decoded body.
     *
     * @param Code $code The non-success status code carried by the response.
     * @param Body $body The decoded response body, preserved for inspection by the caller.
     * @return HttpResponseUnsuccessful The composed exception describing the unsuccessful response.
     */
    public static function from(Code $code, Body $body): HttpResponseUnsuccessful
    {
        return new HttpResponseUnsuccessful(body: $body, statusCode: $code->value);
    }

    /**
     * Creates an HttpResponseUnsuccessful from an integer status, named by the Code enum or not, and the decoded body.
     *
     * @param Body $body The decoded response body, preserved for inspection by the caller.
     * @param int $statusCode The non-success status carried by the response.
     * @return HttpResponseUnsuccessful The composed exception describing the unsuccessful response.
     */
    public static function fromStatusCode(Body $body, int $statusCode): HttpResponseUnsuccessful
    {
        return new HttpResponseUnsuccessful(body: $body, statusCode: $statusCode);
    }

    /**
     * Returns the decoded response body preserved for inspection.
     *
     * @return Body The decoded body of the unsuccessful response.
     */
    public function body(): Body
    {
        return $this->body;
    }

    /**
     * Returns the non-success status code carried by the response.
     *
     * @return Code The status code that triggered the failure.
     * @throws StatusCodeIsUnnamed If the status has no named Code case. Decide with recognizedCode(),
     *                             which never raises, and log statusCode().
     */
    public function code(): Code
    {
        return StatusCode::from(value: $this->statusCode)->code();
    }

    /**
     * Returns the non-success status carried by the response, as an integer.
     *
     * @return int The status that triggered the failure, named by the Code enum or not.
     */
    public function statusCode(): int
    {
        return $this->statusCode;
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
    public function recognizedCode(): Code
    {
        return StatusCode::from(value: $this->statusCode)->recognizedCode();
    }
}
