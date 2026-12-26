<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a Forwarded header, or a part of one, does not follow RFC 7239, or when the header is too large.
 *
 * <p>The message names the part that was refused and never carries its value, which can come from the client
 * and identify a person.</p>
 */
final class ForwardedIsInvalid extends InvalidArgumentException implements HttpException
{
    private const string HOST_REASON = 'Forwarded host is invalid. It must be a host with an optional port.';
    private const string NODE_REASON = 'Forwarded node is invalid. It must be an IPv4 address, a bracketed IPv6 '
        . 'address, unknown, or an obfuscated identifier, with an optional port.';
    private const string PROTO_REASON = 'Forwarded proto is invalid. It must be a URI scheme name.';
    private const string SYNTAX_REASON = 'Forwarded header is malformed. It must follow the RFC 7239 syntax.';
    private const string REPEATED_REASON = 'Forwarded element is invalid. A parameter must not occur more than once.';
    private const string OVERSIZED_REASON = 'Forwarded header is too large. It must have at most 8192 bytes and 64 '
        . 'elements.';

    private function __construct(string $reason)
    {
        parent::__construct(message: $reason);
    }

    /**
     * Creates a ForwardedIsInvalid signaling that a host is not a host with an optional port.
     *
     * @return ForwardedIsInvalid The composed exception describing the refused host.
     */
    public static function host(): ForwardedIsInvalid
    {
        return new ForwardedIsInvalid(reason: ForwardedIsInvalid::HOST_REASON);
    }

    /**
     * Creates a ForwardedIsInvalid signaling that a node is not an RFC 7239 node identifier.
     *
     * @return ForwardedIsInvalid The composed exception describing the refused node.
     */
    public static function node(): ForwardedIsInvalid
    {
        return new ForwardedIsInvalid(reason: ForwardedIsInvalid::NODE_REASON);
    }

    /**
     * Creates a ForwardedIsInvalid signaling that a proto is not a URI scheme name.
     *
     * @return ForwardedIsInvalid The composed exception describing the refused proto.
     */
    public static function proto(): ForwardedIsInvalid
    {
        return new ForwardedIsInvalid(reason: ForwardedIsInvalid::PROTO_REASON);
    }

    /**
     * Creates a ForwardedIsInvalid signaling that the header does not follow the RFC 7239 syntax.
     *
     * @return ForwardedIsInvalid The composed exception describing the malformed header.
     */
    public static function syntax(): ForwardedIsInvalid
    {
        return new ForwardedIsInvalid(reason: ForwardedIsInvalid::SYNTAX_REASON);
    }

    /**
     * Creates a ForwardedIsInvalid signaling that an element carries the same parameter more than once.
     *
     * @return ForwardedIsInvalid The composed exception describing the repeated parameter.
     */
    public static function repeated(): ForwardedIsInvalid
    {
        return new ForwardedIsInvalid(reason: ForwardedIsInvalid::REPEATED_REASON);
    }

    /**
     * Creates a ForwardedIsInvalid signaling that the header has more bytes or elements than the limits accept.
     *
     * @return ForwardedIsInvalid The composed exception describing the header that is too large.
     */
    public static function oversized(): ForwardedIsInvalid
    {
        return new ForwardedIsInvalid(reason: ForwardedIsInvalid::OVERSIZED_REASON);
    }
}
