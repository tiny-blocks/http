<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use Psr\Http\Message\MessageInterface;
use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\Internal\Forwarded\ElementLines;

/**
 * RFC 7239 Forwarded header carrying one element per proxy the request went through, the closest one last.
 *
 * <p><strong>The header can be forged.</strong> A client sends any element it likes, and each proxy appends its own
 * after them, so the first element, and everything before the ones your own proxies appended, is whatever the client
 * wrote. There is no accessor for the client address for that reason. Name the hop you trust with
 * {@see Forwarded::hopFromEnd()}, counting from the end, which the client cannot reach.</p>
 *
 * <p>Parsing is strict: a header that does not follow RFC 7239 raises {@see ForwardedIsInvalid}, whose message never
 * carries the value. Since the client writes part of the header, one with more than 8192 bytes or more than 64
 * elements, over all of its lines, raises it too.</p>
 *
 * @see https://www.rfc-editor.org/rfc/rfc7239
 */
final readonly class Forwarded implements Headerable
{
    private const string NAME = 'Forwarded';

    private function __construct(private ForwardedElements $elements)
    {
    }

    /**
     * Creates a Forwarded from a single element.
     *
     * @param ForwardedElement $element The element describing the request a proxy received.
     * @return Forwarded The created instance.
     */
    public static function of(ForwardedElement $element): Forwarded
    {
        return new Forwarded(elements: ForwardedElements::createFrom(elements: [$element]));
    }

    /**
     * Creates a Forwarded from a header value.
     *
     * @param string $value The header value. An empty one carries no elements, and empty list entries are skipped.
     * @return Forwarded The created instance.
     * @throws ForwardedIsInvalid If the value does not follow RFC 7239 or is larger than the limits.
     */
    public static function from(#[SensitiveParameter] string $value): Forwarded
    {
        return new Forwarded(elements: new ElementLines(lines: [$value])->elements());
    }

    /**
     * Creates a Forwarded from every Forwarded line of a PSR-7 message, in the order they appear.
     *
     * @param MessageInterface $message The PSR-7 message providing the header.
     * @return Forwarded The created instance, without elements when the message has no such header.
     * @throws ForwardedIsInvalid If a line does not follow RFC 7239 or the lines are larger than the limits.
     */
    public static function fromMessage(MessageInterface $message): Forwarded
    {
        return new Forwarded(elements: new ElementLines(lines: $message->getHeader(Forwarded::NAME))->elements());
    }

    /**
     * Appends an element, as a proxy does with the request it forwards.
     *
     * @param ForwardedElement $element The element describing the request this proxy received.
     * @return Forwarded A new Forwarded carrying every existing element followed by the appended one.
     */
    public function and(ForwardedElement $element): Forwarded
    {
        return new Forwarded(elements: $this->elements->add($element));
    }

    public function toArray(): array
    {
        if ($this->elements->isEmpty()) {
            return [];
        }

        $value = $this->elements
            ->map(transformations: static fn(ForwardedElement $element): string => $element->toString())
            ->joinToString(separator: ', ');

        return [Forwarded::NAME => [$value]];
    }

    /**
     * Returns every element, the one of the closest proxy last.
     *
     * <p>Meant for logs and diagnostics. The leading elements can be forged by the client, so do not read an address
     * from a position counted from the start. Use {@see Forwarded::hopFromEnd()} instead.</p>
     *
     * @return ForwardedElements The elements, in the order they appear.
     */
    public function elements(): ForwardedElements
    {
        return $this->elements;
    }

    /**
     * Returns the element at a position counted from the end, where 1 is the one the closest proxy appended.
     *
     * <p>The position is the number of proxies you control that append an element, and it must be known from your
     * infrastructure, never from the request. With one such proxy the position is 1. With two, position 2 is what the
     * outermost one appended, and its <code>for</code> node is the client that connected to it.</p>
     *
     * <p>Trust it only when the application cannot be reached around those proxies and each of them always appends
     * its element. A position past what your proxies appended returns an element the client can forge.</p>
     *
     * @param int $position The position counted from the end, starting at 1.
     * @return ForwardedElement|null The element, or null when there is none at that position.
     */
    public function hopFromEnd(int $position): ?ForwardedElement
    {
        return $this->elements->getBy(index: ($this->elements->count() - $position));
    }
}
