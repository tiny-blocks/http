<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use TinyBlocks\Http\Method;

/**
 * Specialization of <code>HttpException</code> for the PSR-18 client failures a transport maps.
 *
 * Implementations carry the URL, HTTP method, and transport-level reason associated with the
 * failed request, allowing callers to inspect what was attempted and why without unwrapping
 * the previous exception chain. It is not implemented by every failure raised during a send: the
 * redirect failures, RedirectLimitExceeded and RedirectTargetRefused, are PSR-18 request exceptions
 * that carry the request through <code>getRequest()</code> instead, so a catch of this interface
 * alone does not reach them.
 */
interface TransportFailure extends HttpException
{
    /**
     * Returns the URL the failed request targeted.
     *
     * <p>The complete URL, with any user info and query it carries. The message of the exception leaves both out.</p>
     *
     * @return string The fully composed URL associated with the failure.
     */
    public function url(): string;

    /**
     * Returns the HTTP method of the failed request.
     *
     * @return Method The HTTP method associated with the failure.
     */
    public function method(): Method;

    /**
     * Returns the transport-level reason for the failure.
     *
     * <p>The text of the client, without the user info and the query of the URLs in it. The original text stays on
     * the previous exception.</p>
     *
     * @return string The reason text associated with the failure.
     */
    public function reason(): string;
}
