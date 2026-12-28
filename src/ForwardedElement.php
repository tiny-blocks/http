<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\Internal\Forwarded\ParameterName;
use TinyBlocks\Http\Internal\Forwarded\Parameters;

/**
 * Element of a Forwarded header: what a single proxy says about the request it received.
 *
 * <p>Parameters this class does not name are kept and rendered back. Every value is only as trustworthy as whoever
 * wrote the element, see {@see Forwarded}.</p>
 *
 * @see https://www.rfc-editor.org/rfc/rfc7239#section-4
 */
final readonly class ForwardedElement
{
    private function __construct(private Parameters $parameters)
    {
    }

    /**
     * Creates a ForwardedElement from the node that made the request to the proxy.
     *
     * @param ForwardedNode $for The node that made the request.
     * @return ForwardedElement The created instance.
     */
    public static function of(ForwardedNode $for): ForwardedElement
    {
        return new ForwardedElement(
            parameters: Parameters::createFromEmpty()->with(name: ParameterName::FOR, value: $for->toString())
        );
    }

    /**
     * Creates a ForwardedElement from its form in the header.
     *
     * @param string $value The element, such as <code>for=192.0.2.43;proto=https</code>.
     * @return ForwardedElement The created instance.
     * @throws ForwardedIsInvalid If the value does not follow RFC 7239, has no parameter, or repeats one.
     */
    public static function from(#[SensitiveParameter] string $value): ForwardedElement
    {
        return new ForwardedElement(parameters: Parameters::from(value: $value));
    }

    /**
     * Returns the node of the proxy that received the request.
     *
     * @return ForwardedNode|null The <code>by</code> node, or null when absent.
     */
    public function by(): ?ForwardedNode
    {
        return $this->parameters->nodeOf(name: ParameterName::BY);
    }

    /**
     * Returns the node that made the request to the proxy.
     *
     * @return ForwardedNode|null The <code>for</code> node, or null when absent.
     */
    public function for(): ?ForwardedNode
    {
        return $this->parameters->nodeOf(name: ParameterName::FOR);
    }

    /**
     * Returns the Host header as the proxy received it.
     *
     * @return string|null The host, with its port when there is one, or null when absent.
     */
    public function host(): ?string
    {
        return $this->parameters->valueOf(name: ParameterName::HOST);
    }

    /**
     * Returns the protocol the request reached the proxy over.
     *
     * @return string|null The scheme in lowercase, such as <code>https</code>, or null when absent.
     */
    public function proto(): ?string
    {
        return $this->parameters->valueOf(name: ParameterName::PROTO);
    }

    /**
     * Returns a copy of the ForwardedElement with the by node replaced.
     *
     * @param ForwardedNode $node The node of the proxy that received the request.
     * @return ForwardedElement A new instance carrying the node.
     */
    public function withBy(ForwardedNode $node): ForwardedElement
    {
        return new ForwardedElement(
            parameters: $this->parameters->with(name: ParameterName::BY, value: $node->toString())
        );
    }

    /**
     * Returns the ForwardedElement as it is written in the header.
     *
     * @return string The parameters, each one with its name in lowercase and its value quoted.
     */
    public function toString(): string
    {
        return $this->parameters->toString();
    }

    /**
     * Returns a copy of the ForwardedElement with the host replaced.
     *
     * @param string $host The Host header as the proxy received it.
     * @return ForwardedElement A new instance carrying the host.
     * @throws ForwardedIsInvalid If the value is not a host with an optional port.
     */
    public function withHost(#[SensitiveParameter] string $host): ForwardedElement
    {
        return new ForwardedElement(parameters: $this->parameters->with(name: ParameterName::HOST, value: $host));
    }

    /**
     * Returns a copy of the ForwardedElement with the protocol replaced.
     *
     * @param string $proto The protocol the request reached the proxy over, such as <code>https</code>.
     * @return ForwardedElement A new instance carrying the protocol.
     * @throws ForwardedIsInvalid If the value is not a URI scheme name.
     */
    public function withProto(#[SensitiveParameter] string $proto): ForwardedElement
    {
        return new ForwardedElement(parameters: $this->parameters->with(name: ParameterName::PROTO, value: $proto));
    }
}
